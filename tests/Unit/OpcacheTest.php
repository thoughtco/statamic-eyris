<?php

namespace Thoughtco\Eyris\Tests\Unit;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Statamic\Facades\Addon;
use Thoughtco\Eyris\Managers\Agent;
use Thoughtco\Eyris\Tests\TestCase;

class OpcacheTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Http::fake(['*' => Http::response('', 200, ['Content-Type' => 'application/json'])]);

        $this->saveSettings(['installation_id' => 1, 'last_environment_update' => 0]);
    }

    private function saveSettings(array $settings): void
    {
        Addon::get('thoughtco/statamic-eyris')->settings()->set($settings)->save();
    }

    private function setting(string $key)
    {
        return Addon::get('thoughtco/statamic-eyris')->settings()->get($key);
    }

    private function agent(bool $console, bool $opcache): Agent
    {
        return new class($console, $opcache) extends Agent
        {
            public int $saves = 0;

            public function __construct(private bool $console, private bool $opcache)
            {
                parent::__construct();
            }

            public function saveSettings(Collection $settings): void
            {
                $this->saves++;

                parent::saveSettings($settings);
            }

            protected function opcacheEnabled(): bool
            {
                return $this->opcache;
            }

            protected function runningInConsole(): bool
            {
                return $this->console;
            }
        };
    }

    private function assertReported(bool $expected): void
    {
        Http::assertSent(fn ($request) => json_decode($request->body(), true)['php']['opcache_enabled'] === $expected);
    }

    #[Test]
    public function reports_the_current_status_from_web_requests()
    {
        $this->saveSettings(['installation_id' => 1, 'last_environment_update' => 0, 'opcache_enabled' => 1]);

        $this->agent(console: false, opcache: false)->updateEnvironment();

        $this->assertReported(false);
        $this->assertEquals(0, $this->setting('opcache_enabled'));
    }

    #[Test]
    public function reports_the_web_status_from_the_console()
    {
        $this->saveSettings(['installation_id' => 1, 'last_environment_update' => 0, 'opcache_enabled' => 1]);

        $this->agent(console: true, opcache: false)->updateEnvironment();

        $this->assertReported(true);
        $this->assertEquals(1, $this->setting('opcache_enabled'));
    }

    #[Test]
    public function reports_disabled_from_the_console_until_the_web_status_is_known()
    {
        $this->agent(console: true, opcache: true)->updateEnvironment();

        $this->assertReported(false);
        $this->assertNull($this->setting('opcache_enabled'));
    }

    #[Test]
    public function records_the_web_status_only_when_it_changes()
    {
        $agent = $this->agent(console: false, opcache: true);

        $agent->recordOpcacheStatus();
        $agent->recordOpcacheStatus();

        $this->assertEquals(1, $this->setting('opcache_enabled'));
        $this->assertSame(1, $agent->saves);
        $this->assertEquals(1, $this->setting('installation_id'));
    }

    #[Test]
    public function records_disabled_only_once()
    {
        $agent = $this->agent(console: false, opcache: false);

        $agent->recordOpcacheStatus();
        $agent->recordOpcacheStatus();

        $this->assertEquals(0, $this->setting('opcache_enabled'));
        $this->assertSame(1, $agent->saves);
    }

    #[Test]
    public function does_not_record_the_console_status()
    {
        $agent = $this->agent(console: true, opcache: true);

        $agent->recordOpcacheStatus();

        $this->assertNull($this->setting('opcache_enabled'));
        $this->assertSame(0, $agent->saves);
    }
}
