"""Local Ollama client used by the Betly AI analysis layer.

The client is deliberately defensive: Ollama runs on the same 4-core VPS as
Laravel, MySQL and Redis, so it is treated as an optional, strictly
rate-limited service. A missing or slow LLM must never take down the
deterministic prediction path.
"""

from __future__ import annotations

import asyncio
import hashlib
import json
import logging
import time
from dataclasses import dataclass, field
from functools import lru_cache
from typing import Any

import httpx
from pydantic import BaseModel, Field
from pydantic_settings import BaseSettings, SettingsConfigDict


logger = logging.getLogger("betly.ai.ollama")

# asyncio primitives bind to the running loop on first use. TestClient can spin
# up more than one loop over a process lifetime, so the semaphore is kept per
# loop instead of at module import time.
_SEMAPHORES: dict[tuple[int, int], asyncio.Semaphore] = {}
_CACHE: dict[str, tuple[float, dict[str, Any]]] = {}


class OllamaError(RuntimeError):
    """Base error with a stable, non-sensitive code for API responses."""

    code = "ollama_error"


class OllamaDisabled(OllamaError):
    code = "disabled"


class OllamaUnavailable(OllamaError):
    code = "unavailable"


class OllamaTimeout(OllamaError):
    code = "timeout"


class OllamaInvalidResponse(OllamaError):
    code = "invalid_response"


class OllamaEmptyAnalysis(OllamaInvalidResponse):
    """The model returned valid JSON that carried no review content."""

    code = "empty_analysis"


class OllamaInventedStat(OllamaInvalidResponse):
    """The model quoted a number that was not present in the evidence pack."""

    code = "invented_percentage"


class OllamaSettings(BaseSettings):
    model_config = SettingsConfigDict(env_prefix="", env_file=".env", extra="ignore")

    ollama_base_url: str = "http://127.0.0.1:11434"
    ollama_model: str = "qwen3:4b"
    ollama_timeout: float = 120.0
    ollama_connect_timeout: float = 5.0
    ollama_enabled: bool = True

    # VPS protection. Ollama itself runs with OLLAMA_NUM_PARALLEL=1; mirroring
    # that here stops a queue burst from stacking requests at the socket.
    ollama_max_concurrency: int = Field(default=1, ge=1, le=4)
    ollama_retries: int = Field(default=1, ge=0, le=3)
    ollama_cache_ttl: int = Field(default=900, ge=0)
    # CPU-only inference is slow on a shared 4-core VPS. A tight output budget
    # keeps one analysis inside OLLAMA_TIMEOUT instead of queueing for minutes.
    ollama_max_output_tokens: int = Field(default=400, ge=100, le=4000)
    ollama_num_ctx: int = Field(default=3072, ge=1024, le=32768)
    ollama_num_thread: int = Field(default=4, ge=1, le=16)
    ollama_keep_alive: str = "10m"
    ollama_temperature: float = Field(default=0.0, ge=0.0, le=1.0)

    @property
    def chat_url(self) -> str:
        return f"{self.ollama_base_url.rstrip('/')}/api/chat"

    @property
    def tags_url(self) -> str:
        return f"{self.ollama_base_url.rstrip('/')}/api/tags"


@lru_cache
def get_ollama_settings() -> OllamaSettings:
    return OllamaSettings()


def reload_ollama_settings() -> OllamaSettings:
    get_ollama_settings.cache_clear()
    return get_ollama_settings()


def reset_client_state() -> None:
    """Test hook: clear the in-process cache and semaphores."""

    _CACHE.clear()
    _SEMAPHORES.clear()


@dataclass(slots=True)
class ChatResult:
    data: dict[str, Any]
    latency_ms: int
    cached: bool = False
    prompt_tokens: int | None = None
    completion_tokens: int | None = None
    attempts: int = 1
    meta: dict[str, Any] = field(default_factory=dict)


class OllamaModelHealth(BaseModel):
    status: str
    enabled: bool
    model: str
    model_available: bool
    base_url: str
    latency_ms: int | None = None
    models: list[str] = Field(default_factory=list)
    error: str | None = None


def _semaphore(limit: int) -> asyncio.Semaphore:
    loop = asyncio.get_running_loop()
    key = (id(loop), limit)
    if key not in _SEMAPHORES:
        _SEMAPHORES[key] = asyncio.Semaphore(limit)
    return _SEMAPHORES[key]


def _cache_key(system: str, user: str, model: str) -> str:
    digest = hashlib.sha256()
    digest.update(model.encode("utf-8"))
    digest.update(b"\0system\0")
    digest.update(system.encode("utf-8"))
    digest.update(b"\0user\0")
    digest.update(user.encode("utf-8"))

    return digest.hexdigest()


def _extract_json(content: str) -> dict[str, Any]:
    """Parse a JSON object from model output, tolerating fences and prose."""

    text = content.strip()
    if not text:
        raise OllamaInvalidResponse("The model returned an empty response.")

    if text.startswith("```"):
        text = text.strip("`")
        if text.lower().startswith("json"):
            text = text[4:]
        text = text.strip()

    try:
        parsed = json.loads(text)
        if isinstance(parsed, dict):
            return parsed
    except json.JSONDecodeError:
        pass

    decoder = json.JSONDecoder()
    for index, character in enumerate(text):
        if character != "{":
            continue
        try:
            parsed, _ = decoder.raw_decode(text[index:])
        except json.JSONDecodeError:
            continue
        if isinstance(parsed, dict):
            return parsed

    raise OllamaInvalidResponse("The model did not return a JSON object.")


def _model_matches(requested: str, available: str) -> bool:
    if requested == available:
        return True
    if ":" not in requested:
        return available.split(":", 1)[0] == requested

    return False


class OllamaClient:
    """Async client with bounded concurrency, retries and response caching."""

    def __init__(self, settings: OllamaSettings | None = None) -> None:
        self.settings = settings or get_ollama_settings()

    @property
    def enabled(self) -> bool:
        return self.settings.ollama_enabled

    async def health(self, timeout: float = 5.0) -> OllamaModelHealth:
        settings = self.settings
        base = {
            "enabled": settings.ollama_enabled,
            "model": settings.ollama_model,
            "base_url": settings.ollama_base_url,
        }

        if not settings.ollama_enabled:
            return OllamaModelHealth(status="disabled", models=[], model_available=False, **base)

        started = time.perf_counter()
        try:
            async with httpx.AsyncClient(timeout=timeout) as client:
                response = await client.get(settings.tags_url)
                response.raise_for_status()
                payload = response.json()
        except (httpx.TimeoutException, TimeoutError):
            return OllamaModelHealth(
                status="unavailable",
                latency_ms=int((time.perf_counter() - started) * 1000),
                error="timeout",
                models=[],
                model_available=False,
                **base,
            )
        except (httpx.HTTPError, ValueError, json.JSONDecodeError) as exc:
            logger.warning("Ollama health check failed: %s", type(exc).__name__)
            return OllamaModelHealth(
                status="unavailable",
                latency_ms=int((time.perf_counter() - started) * 1000),
                error="connection_failed",
                models=[],
                model_available=False,
                **base,
            )

        models = [str(model.get("name", "")) for model in payload.get("models", []) if isinstance(model, dict)]
        available = any(_model_matches(settings.ollama_model, name) for name in models)

        return OllamaModelHealth(
            status="ok" if available else "model_missing",
            latency_ms=int((time.perf_counter() - started) * 1000),
            model_available=available,
            models=models,
            **base,
        )

    async def chat_json(
        self,
        *,
        system: str,
        user: str,
        cache_key: str | None = None,
        use_cache: bool = True,
    ) -> ChatResult:
        """Return a validated JSON object from a deterministic chat call.

        Raises OllamaDisabled / OllamaUnavailable / OllamaTimeout /
        OllamaInvalidResponse so callers can fall back without parsing strings.
        """

        settings = self.settings
        if not settings.ollama_enabled:
            raise OllamaDisabled("Ollama analysis is disabled by configuration.")

        key = _cache_key(system, user, settings.ollama_model) if cache_key is None else cache_key

        if use_cache and settings.ollama_cache_ttl > 0:
            cached = self._read_cache(key, settings.ollama_cache_ttl)
            if cached is not None:
                return ChatResult(
                    data=cached["data"],
                    latency_ms=0,
                    cached=True,
                    prompt_tokens=cached.get("prompt_tokens"),
                    completion_tokens=cached.get("completion_tokens"),
                    meta={"cache": "hit"},
                )

        payload = {
            "model": settings.ollama_model,
            "stream": False,
            "think": False,
            "format": "json",
            "keep_alive": settings.ollama_keep_alive,
            "options": {
                "temperature": settings.ollama_temperature,
                "num_predict": settings.ollama_max_output_tokens,
                "num_ctx": settings.ollama_num_ctx,
                "num_thread": settings.ollama_num_thread,
                "seed": 42,
            },
            "messages": [
                {"role": "system", "content": system},
                {"role": "user", "content": user},
            ],
        }

        attempts = 0
        last_error: OllamaError | None = None
        semaphore = _semaphore(settings.ollama_max_concurrency)

        async with semaphore:
            while attempts <= settings.ollama_retries:
                attempts += 1
                started = time.perf_counter()
                try:
                    async with httpx.AsyncClient(
                        timeout=httpx.Timeout(
                            settings.ollama_timeout,
                            connect=settings.ollama_connect_timeout,
                        )
                    ) as client:
                        response = await client.post(settings.chat_url, json=payload)

                    latency_ms = int((time.perf_counter() - started) * 1000)

                    if response.status_code >= 500 and attempts <= settings.ollama_retries:
                        last_error = OllamaUnavailable(f"Ollama returned HTTP {response.status_code}.")
                        logger.warning(
                            "Ollama chat attempt %s failed with HTTP %s (model=%s, latency_ms=%s)",
                            attempts,
                            response.status_code,
                            settings.ollama_model,
                            latency_ms,
                        )
                        await asyncio.sleep(0.5 * attempts)
                        continue

                    response.raise_for_status()
                    body = response.json()
                    message = body.get("message") if isinstance(body, dict) else None
                    content = message.get("content") if isinstance(message, dict) else None

                    if not isinstance(content, str):
                        raise OllamaInvalidResponse("Ollama response did not contain message content.")

                    data = _extract_json(content)
                    result = ChatResult(
                        data=data,
                        latency_ms=latency_ms,
                        prompt_tokens=int(body.get("prompt_eval_count") or 0) or None,
                        completion_tokens=int(body.get("eval_count") or 0) or None,
                        attempts=attempts,
                    )

                    if use_cache and settings.ollama_cache_ttl > 0:
                        self._write_cache(key, result)

                    logger.info(
                        "Ollama analysis completed (model=%s, latency_ms=%s, attempts=%s, prompt_tokens=%s, completion_tokens=%s)",
                        settings.ollama_model,
                        latency_ms,
                        attempts,
                        result.prompt_tokens,
                        result.completion_tokens,
                    )

                    return result
                except httpx.TimeoutException as exc:
                    # Never retry a timeout: on CPU-only inference a second
                    # attempt doubles the wait and starves the other workers.
                    logger.warning(
                        "Ollama chat timed out after %ss (model=%s, attempts=%s)",
                        settings.ollama_timeout,
                        settings.ollama_model,
                        attempts,
                    )
                    raise OllamaTimeout("Ollama request timed out.") from exc
                except httpx.HTTPStatusError as exc:
                    status_code = exc.response.status_code
                    if status_code >= 500 and attempts <= settings.ollama_retries:
                        last_error = OllamaUnavailable(f"Ollama returned HTTP {status_code}.")
                        await asyncio.sleep(0.5 * attempts)
                        continue
                    logger.warning("Ollama chat failed with HTTP %s", status_code)
                    raise OllamaUnavailable(f"Ollama returned HTTP {status_code}.") from exc
                except (httpx.HTTPError, OSError) as exc:
                    last_error = OllamaUnavailable("Ollama is not reachable.")
                    logger.warning("Ollama chat attempt %s could not connect (%s)", attempts, type(exc).__name__)
                    if attempts > settings.ollama_retries:
                        raise last_error from exc
                except (ValueError, json.JSONDecodeError) as exc:
                    raise OllamaInvalidResponse("Ollama returned malformed JSON.") from exc
                except OllamaInvalidResponse:
                    raise

                await asyncio.sleep(0.5 * attempts)

        raise last_error or OllamaUnavailable("Ollama request failed.")

    def _read_cache(self, key: str, ttl: int) -> dict[str, Any] | None:
        entry = _CACHE.get(key)
        if entry is None:
            return None

        stored_at, value = entry
        if time.time() - stored_at > ttl:
            _CACHE.pop(key, None)
            return None

        return value

    def _write_cache(self, key: str, result: ChatResult) -> None:
        # Bound the map so a long-running engine cannot grow without limit.
        if len(_CACHE) >= 512:
            oldest = min(_CACHE.items(), key=lambda item: item[1][0])[0]
            _CACHE.pop(oldest, None)

        _CACHE[key] = (
            time.time(),
            {
                "data": result.data,
                "prompt_tokens": result.prompt_tokens,
                "completion_tokens": result.completion_tokens,
            },
        )
