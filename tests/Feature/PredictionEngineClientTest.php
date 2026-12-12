<?php

namespace Tests\Feature;

use App\Services\Prediction\PredictionEngineClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PredictionEngineClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
    }

    public function test_encoded_training_payload_is_sent_without_re_encoding(): void
    {
        Http::fake([
            'engine.test/train' => Http::response(['trained' => true, 'samples' => 2]),
        ]);

        $client = new PredictionEngineClient('http://engine.test', 20, true);
        $json = '{"matches":[{"fixture_id":1},{"fixture_id":2}],"notes":"provider dataset"}';

        $result = $client->trainEncoded($json);

        $this->assertTrue($result['trained']);
        $this->assertSame(2, $result['samples']);

        Http::assertSent(fn ($request): bool => $request->url() === 'http://engine.test/train'
            && $request->method() === 'POST'
            && $request->body() === $json
            && $request->header('Content-Type')[0] === 'application/json');
    }

    public function test_encoded_backtest_payload_is_sent_without_re_encoding(): void
    {
        Http::fake([
            'engine.test/backtest' => Http::response(['folds' => [], 'aggregate' => []]),
        ]);

        $client = new PredictionEngineClient('http://engine.test', 20, true);
        $json = '{"matches":[],"folds":4}';

        $result = $client->backtestEncoded($json);

        $this->assertSame([], $result['folds']);

        Http::assertSent(fn ($request): bool => $request->url() === 'http://engine.test/backtest'
            && $request->body() === $json);
    }
}
