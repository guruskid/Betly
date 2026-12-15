import pytest

from app import main


@pytest.fixture(autouse=True)
def disable_train_token(monkeypatch: pytest.MonkeyPatch) -> None:
    """Keep tests independent of the local ai-engine/.env secret."""

    monkeypatch.setenv("AI_ENGINE_TRAIN_TOKEN", "")
    monkeypatch.setattr(main.settings, "train_token", "")


@pytest.fixture
def anyio_backend() -> str:
    """Run async tests on asyncio only (trio is not a project dependency)."""

    return "asyncio"
