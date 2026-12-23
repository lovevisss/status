<?php

namespace Tests\Feature;

use App\Models\MonitorCheck;
use App\Models\MonitorService;
use App\Services\MonitorRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StatusMonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_status_api_shows_pending_confirmed_and_stale_states(): void
    {
        config()->set('monitors.alerts.recipients', '[{"id":"20230001","email":"person@example.edu.cn"}]');
        Http::fake([
            'https://www.zufedfc.edu.cn*' => Http::response('OK', 200),
            'https://party.zufedfc.edu.cn*' => Http::response('Unavailable', 503),
            'http://webvpn.zufedfc.edu.cn/*' => Http::response('Login', 200),
        ]);

        $this->postJson('/api/status/check')->assertNotFound();
        app(MonitorRunner::class)->run();
        $this->getJson('/api/status')->assertOk()
            ->assertJsonPath('services.0.state', 'up')
            ->assertJsonPath('services.1.state', 'pending')
            ->assertJsonPath('services.1.status_code', 503)
            ->assertJsonPath('services.2.state', 'up')
            ->assertJsonPath('historyDays', 30);
        $this->assertSame(3, MonitorCheck::count());

        app(MonitorRunner::class)->run();
        $this->getJson('/api/status')->assertJsonPath('services.1.state', 'down')
            ->assertJsonCount(1, 'incidents');

        $this->travel(6)->minutes();
        $this->getJson('/api/status')->assertJsonPath('services.1.state', 'unknown')
            ->assertJsonPath('services.1.has_gaps', true);
    }

    public function test_history_groups_by_shanghai_day_and_excludes_maintenance_from_uptime(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(16, 3));
        $key = MonitorService::query()->orderBy('sort_order')->orderBy('id')->firstOrFail()->key;

        foreach ([
            ['2026-12-01 15:56:00', true, false],
            ['2026-12-01 15:58:00', false, false],
            ['2026-12-01 16:02:00', false, true],
        ] as [$checkedAt, $isUp, $maintenance]) {
            MonitorCheck::create([
                'service_key' => $key,
                'checked_at' => $checkedAt,
                'is_up' => $isUp,
                'is_maintenance' => $maintenance,
            ]);
        }

        $this->getJson('/api/status')->assertOk()
            ->assertJsonPath('services.0.days.2026-12-01.state', 'degraded')
            ->assertJsonPath('services.0.days.2026-12-01.count', 2)
            ->assertJsonPath('services.0.days.2026-12-02.state', 'maintenance')
            ->assertJsonPath('services.0.days.2026-12-02.maintenance', true)
            ->assertJsonPath('services.0.uptime', 50)
            ->assertJsonPath('services.0.has_gaps', true)
            ->assertJsonPath('services.0.checked_at', '2026-12-01T16:02:00+00:00');
    }
}
