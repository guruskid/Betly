<?php

namespace Tests\Unit;

use App\Services\Bookmakers\PredictionMatcher;
use App\Services\Football\TeamNameResolver;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

class AliasMapTest extends TestCase
{
    public function test_team_aliases_do_not_form_cycles(): void
    {
        $this->assertNoCycles($this->aliasesOf(PredictionMatcher::class, 'teamAliases'), 'PredictionMatcher');
    }

    public function test_import_aliases_do_not_form_cycles(): void
    {
        $this->assertNoCycles($this->aliasesOf(TeamNameResolver::class, 'aliases'), 'TeamNameResolver');
    }

    /**
     * @param  array<string, string>  $aliases
     */
    private function assertNoCycles(array $aliases, string $class): void
    {
        $cycles = [];

        foreach ($aliases as $from => $to) {
            if ($to === $from || ! isset($aliases[$to])) {
                continue;
            }

            if ($aliases[$to] !== $to) {
                $cycles[] = $from.' -> '.$to.' -> '.$aliases[$to];
            }
        }

        $this->assertSame([], $cycles, $class.' alias map contains a cycle, so the two names can never match.');
    }

    /**
     * @return array<string, string>
     */
    private function aliasesOf(string $class, string $property): array
    {
        $reflection = new ReflectionClass($class);
        $instance = $reflection->newInstanceWithoutConstructor();

        return $reflection->getProperty($property)->getValue($instance);
    }
}
