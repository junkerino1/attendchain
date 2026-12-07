<?php

/**
 * Author: Chaw Chun Jia (2509815)
 * Module: Module 4 & Module 5 Unit Tests
 * Description: Verifies Strategy Pattern switching/execution and NotificationSanitizer
 *              defenses against email header injection and stored XSS payloads.
 */

namespace Tests\Unit;

use App\DTOs\AnalyticsFilter;
use App\Services\Analytics\AnalyticsContext;
use App\Services\Notifications\NotificationSanitizer;
use Database\Seeders\AttendChainModule4And5Seeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use Tests\TestCase;

class AnalyticsStrategyAndSanitizerTest extends TestCase
{
    use RefreshDatabase;

    public function test_analytics_context_switches_and_executes_all_strategies(): void
    {
        config(['attendchain.integration.demo_fixtures' => true]);
        $this->seed(AttendChainModule4And5Seeder::class);

        /** @var AnalyticsContext $context */
        $context = $this->app->make(AnalyticsContext::class);

        $this->assertEqualsCanonicalizing(
            ['turn_up', 'low_attendance', 'leave_trends'],
            $context->availableIdentifiers()
        );

        $filter = new AnalyticsFilter();

        $turnUp = $context->useStrategy('turn_up')->execute($filter);
        $this->assertSame('turn_up', $turnUp->strategyKey);
        $this->assertGreaterThan(0, count($turnUp->rows));
        $this->assertArrayHasKey('overall_turn_up_rate', $turnUp->summary);

        $limited = $context->useStrategy('turn_up')->execute(new AnalyticsFilter(limit: 1));
        $this->assertCount(1, $limited->rows);
        $this->assertSame($turnUp->summary, $limited->summary);

        $lowRisk = $context->useStrategy('low_attendance')->execute($filter);
        $this->assertSame('low_attendance', $lowRisk->strategyKey);
        $this->assertGreaterThan(0, count($lowRisk->rows));
        $this->assertEquals(80.0, $lowRisk->summary['threshold_percentage']);

        $leaveTrends = $context->useStrategy('leave_trends')->execute($filter);
        $this->assertSame('leave_trends', $leaveTrends->strategyKey);
        $this->assertArrayHasKey('leave', $leaveTrends->summary);
        $this->assertArrayHasKey('replacement', $leaveTrends->summary);

        $all = $context->executeAll($filter);
        $this->assertCount(3, $all);
    }

    public function test_analytics_context_throws_on_unknown_strategy(): void
    {
        /** @var AnalyticsContext $context */
        $context = $this->app->make(AnalyticsContext::class);

        $this->expectException(InvalidArgumentException::class);
        $context->useStrategy('non_existent_strategy');
    }

    public function test_notification_sanitizer_neutralizes_crlf_and_xss(): void
    {
        $sanitizer = new NotificationSanitizer();

        $dirtyHeader = "Low Attendance\r\nBcc: attacker@evil.test\nSubject: Hijacked\x00";
        $cleanHeader = $sanitizer->sanitizeHeader($dirtyHeader);

        $this->assertStringNotContainsString("\r", $cleanHeader);
        $this->assertStringNotContainsString("\n", $cleanHeader);
        $this->assertStringNotContainsString("\x00", $cleanHeader);

        $dirtyBody = "<script>alert('xss')</script>Student <b>25WMR09802</b> is below 80%.\r\nKeep safe.";
        $cleanBody = $sanitizer->sanitizeBody($dirtyBody);

        $this->assertStringNotContainsString('<script>', $cleanBody);
        $this->assertStringNotContainsString('<b>', $cleanBody);
        $this->assertStringContainsString('Student 25WMR09802 is below 80%.', $cleanBody);

        $cleanMetadata = $sanitizer->sanitizeMetadata([
            'course code!' => '<img src=x onerror=alert(1)>BMIT3173',
            'nested_ignored' => ['should_be_dropped'],
            'percentage' => 62.5,
        ]);

        $this->assertArrayHasKey('course_code_', $cleanMetadata);
        $this->assertSame('BMIT3173', $cleanMetadata['course_code_']);
        $this->assertArrayNotHasKey('nested_ignored', $cleanMetadata);
        $this->assertSame(62.5, $cleanMetadata['percentage']);
    }
}
