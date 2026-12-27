<?php

namespace App\Services\Prediction;

use App\Services\ProviderCircuitBreaker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PredictionEngineClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeout = 20,
        private readonly bool $enabled = true,
        private readonly ProviderCircuitBreaker $circuitBreaker = new ProviderCircuitBreaker,
    ) {}

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    /**
     * @param  array<int, array<string, mixed>>  $fixtures
     * @return array{fixtures: array<int, array<string, mixed>>, model: array<string, mixed>}
     */
    public function predict(array $fixtures): array
    {
        return $this->post('/predict', ['fixtures' => $fixtures], retries: 1);
    }

    /**
     * @return array<string, mixed>
     */
    public function modelInfo(): array
    {
        return $this->get('/model');
    }

    /**
     * @return array<string, mixed>
     */
    public function health(): array
    {
        return $this->get('/health');
    }

    /**
     * Ollama/Qwen connectivity probe served by the Python engine.
     *
     * @return array<string, mixed>
     */
    public function analysisHealth(): array
    {
        return $this->get('/ai/health', 'ai-analysis');
    }

    /**
     * Ask the analysis layer to review a fixture. Never called from a page
     * request: only the queued analysis job uses this path.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function analyse(array $payload): array
    {
        return $this->post(
            '/analysis',
            $payload,
            timeout: (int) config('betly.analysis.timeout', 180),
            retries: 0,
            provider: 'ai-analysis',
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $matches
     * @return array<string, mixed>
     */
    public function train(array $matches, ?string $notes = null): array
    {
        $token = config('services.betly_ai.train_token');

        return $this->post(
            '/train',
            ['matches' => $matches, 'notes' => $notes],
            $token ? ['X-Train-Token' => $token] : [],
            timeout: 600,
            retries: 0,
        );
    }

    /**
     * Send a payload that is already JSON encoded. Large training sets use this
     * path so Guzzle does not hold a second encoded copy of the dataset in
     * memory (the PHP CLI memory limit is shared with the dataset itself).
     *
     * @return array<string, mixed>
     */
    public function trainEncoded(string $json): array
    {
        $token = config('services.betly_ai.train_token');

        return $this->postRaw(
            '/train',
            $json,
            $token ? ['X-Train-Token' => $token] : [],
            timeout: 600,
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $matches
     * @return array<string, mixed>
     */
    public function backtest(array $matches, int $folds = 4): array
    {
        $token = config('services.betly_ai.train_token');

        return $this->post(
            '/backtest',
            ['matches' => $matches, 'folds' => $folds],
            $token ? ['X-Train-Token' => $token] : [],
            timeout: 900,
            retries: 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function backtestEncoded(string $json): array
    {
        $token = config('services.betly_ai.train_token');

        return $this->postRaw(
            '/backtest',
            $json,
            $token ? ['X-Train-Token' => $token] : [],
            timeout: 900,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function intelligenceOverview(): array
    {
        return $this->get('/intelligence/overview');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function intelligenceRegistry(array $filters = []): array
    {
        $query = array_filter($filters, fn (mixed $value): bool => $value !== null && $value !== '');
        $path = '/intelligence/registry'.($query !== [] ? '?'.http_build_query($query) : '');

        return $this->get($path);
    }

    /**
     * @return array<string, mixed>
     */
    public function intelligenceModel(string $modelId): array
    {
        return $this->get('/intelligence/model/'.rawurlencode($modelId));
    }

    /**
     * @return array<string, mixed>
     */
    public function intelligenceSports(): array
    {
        return $this->get('/intelligence/sports');
    }

    /**
     * @return array<string, mixed>
     */
    public function intelligenceAlgorithms(): array
    {
        return $this->get('/intelligence/algorithms');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function tuneHyperparameters(array $payload): array
    {
        return $this->post('/intelligence/tune', $payload, $this->trainHeaders(), timeout: 900, retries: 0);
    }

    /**
     * @return array<string, mixed>
     */
    public function tuneHyperparametersEncoded(string $json): array
    {
        return $this->postRaw('/intelligence/tune', $json, $this->trainHeaders(), timeout: 900);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function compareModels(array $payload): array
    {
        return $this->post(
            '/intelligence/compare',
            $payload,
            $this->trainHeaders(),
            timeout: 900,
            retries: 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function compareModelsEncoded(string $json): array
    {
        return $this->postRaw('/intelligence/compare', $json, $this->trainHeaders(), timeout: 1800);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function trainCandidates(array $payload): array
    {
        return $this->post(
            '/intelligence/candidates',
            $payload,
            $this->trainHeaders(),
            timeout: 900,
            retries: 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function trainCandidatesEncoded(string $json): array
    {
        return $this->postRaw('/intelligence/candidates', $json, $this->trainHeaders(), timeout: 1800);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createEnsemble(array $payload): array
    {
        return $this->post(
            '/intelligence/ensembles',
            $payload,
            $this->trainHeaders(),
            timeout: 900,
            retries: 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function createEnsembleEncoded(string $json): array
    {
        return $this->postRaw('/intelligence/ensembles', $json, $this->trainHeaders(), timeout: 1800);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function ensembles(array $filters = []): array
    {
        $query = array_filter($filters, fn (mixed $value): bool => $value !== null && $value !== '');
        $path = '/intelligence/ensembles'.($query !== [] ? '?'.http_build_query($query) : '');

        return $this->get($path);
    }

    /**
     * @return array<string, mixed>
     */
    public function promoteModel(string $modelId, string $approvedBy, ?string $reason = null): array
    {
        return $this->post(
            '/intelligence/promote',
            ['model_id' => $modelId, 'approved_by' => $approvedBy, 'reason' => $reason],
            $this->trainHeaders(),
            retries: 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rejectModel(string $modelId, string $rejectedBy, ?string $reason = null): array
    {
        return $this->post(
            '/intelligence/reject',
            ['model_id' => $modelId, 'rejected_by' => $rejectedBy, 'reason' => $reason],
            $this->trainHeaders(),
            retries: 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function rollbackModel(string $sport, string $market, string $actor, ?string $reason = null, ?string $targetModelId = null): array
    {
        return $this->post(
            '/intelligence/rollback',
            array_filter([
                'sport' => $sport,
                'market' => $market,
                'rolled_back_by' => $actor,
                'reason' => $reason,
                'target_model_id' => $targetModelId,
            ], fn (mixed $value): bool => $value !== null && $value !== ''),
            $this->trainHeaders(),
            retries: 0,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function deployments(int $limit = 100): array
    {
        return $this->get('/intelligence/deployments?'.http_build_query(['limit' => $limit]));
    }

    /**
     * @return array<string, mixed>
     */
    public function comparisons(int $limit = 20): array
    {
        return $this->get('/intelligence/comparisons?'.http_build_query(['limit' => $limit]));
    }

    /**
     * @return array<string, mixed>
     */
    public function monitor(): array
    {
        return $this->get('/intelligence/monitor');
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    public function feedback(string $modelId, array $rows): array
    {
        return $this->post(
            '/intelligence/feedback',
            ['model_id' => $modelId, 'rows' => $rows],
            $this->trainHeaders(),
            retries: 0,
        );
    }

    /**
     * @return array<string, string>
     */
    private function trainHeaders(): array
    {
        $token = config('services.betly_ai.train_token');

        return $token ? ['X-Train-Token' => (string) $token] : [];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function post(string $path, array $payload, array $headers = [], ?int $timeout = null, int $retries = 2, string $provider = 'ai-engine'): array
    {
        if (! $this->enabled) {
            throw new PredictionEngineException('AI engine is disabled by configuration.');
        }

        return $this->withCircuitBreaker(
            fn (): array => $this->performPost($path, $payload, $headers, $timeout, $retries),
            $provider,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function performPost(string $path, array $payload, array $headers, ?int $timeout, int $retries): array
    {
        if (! $this->enabled) {
            throw new PredictionEngineException('AI engine is disabled by configuration.');
        }

        try {
            $request = Http::baseUrl(rtrim($this->baseUrl, '/'))
                ->withHeaders($headers)
                ->acceptJson()
                ->timeout($timeout ?? $this->timeout);

            if ($retries > 0) {
                $request = $request->retry($retries, 400, throw: false);
            }

            $response = $request->post($path, $payload);
        } catch (ConnectionException $exception) {
            Log::error('AI engine connection failed', ['path' => $path, 'error' => $exception->getMessage()]);
            throw new PredictionEngineException('The prediction engine is unavailable. Start the AI service and retry.', previous: $exception);
        }

        if (! $response->successful()) {
            Log::error('AI engine returned an error', ['path' => $path, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 1000)]);
            $detail = $response->json('detail');
            $message = is_array($detail) ? json_encode($detail) : ($detail ?? 'Unknown error');
            throw new PredictionEngineException("Prediction engine error ({$response->status()}): {$message}");
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new PredictionEngineException('The prediction engine returned an invalid response.');
        }

        return $json;
    }

    /**
     * @param  array<string, string>  $headers
     * @return array<string, mixed>
     */
    private function postRaw(string $path, string $json, array $headers = [], ?int $timeout = null): array
    {
        return $this->withCircuitBreaker(function () use ($path, $json, $headers, $timeout): array {
            if (! $this->enabled) {
                throw new PredictionEngineException('AI engine is disabled by configuration.');
            }

            try {
                $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
                    ->withHeaders($headers)
                    ->acceptJson()
                    ->timeout($timeout ?? $this->timeout)
                    ->withBody($json, 'application/json')
                    ->post($path);
            } catch (ConnectionException $exception) {
                Log::error('AI engine connection failed', ['path' => $path, 'error' => $exception->getMessage()]);
                throw new PredictionEngineException('The prediction engine is unavailable. Start the AI service and retry.', previous: $exception);
            }

            if (! $response->successful()) {
                Log::error('AI engine returned an error', ['path' => $path, 'status' => $response->status(), 'body' => mb_substr($response->body(), 0, 1000)]);
                $detail = $response->json('detail');
                $message = is_array($detail) ? json_encode($detail) : ($detail ?? 'Unknown error');
                throw new PredictionEngineException("Prediction engine error ({$response->status()}): {$message}");
            }

            $decoded = $response->json();

            if (! is_array($decoded)) {
                throw new PredictionEngineException('The prediction engine returned an invalid response.');
            }

            return $decoded;
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function get(string $path, string $provider = 'ai-engine'): array
    {
        if (! $this->enabled) {
            throw new PredictionEngineException('AI engine is disabled by configuration.');
        }

        return $this->withCircuitBreaker(fn (): array => $this->performGet($path), $provider);
    }

    /**
     * @return array<string, mixed>
     */
    private function performGet(string $path): array
    {
        if (! $this->enabled) {
            throw new PredictionEngineException('AI engine is disabled by configuration.');
        }

        try {
            $response = Http::baseUrl(rtrim($this->baseUrl, '/'))
                ->acceptJson()
                ->timeout($this->timeout)
                ->retry(1, 300, throw: false)
                ->get($path);
        } catch (ConnectionException $exception) {
            throw new PredictionEngineException('The prediction engine is unavailable.', previous: $exception);
        }

        if (! $response->successful()) {
            throw new PredictionEngineException("Prediction engine error ({$response->status()}).");
        }

        return $response->json() ?? [];
    }

    /**
     * @param  \Closure(): array<string, mixed>  $operation
     * @return array<string, mixed>
     */
    private function withCircuitBreaker(\Closure $operation, string $provider = 'ai-engine'): array
    {
        try {
            return $this->circuitBreaker->call($provider, $operation);
        } catch (PredictionEngineException $exception) {
            throw $exception;
        } catch (\Throwable $exception) {
            throw new PredictionEngineException('The prediction engine circuit is open. Try again shortly.', previous: $exception);
        }
    }
}
