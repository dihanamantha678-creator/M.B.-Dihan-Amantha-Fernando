<?php

namespace Tests\Unit;

use App\Support\Duration;
use PHPUnit\Framework\TestCase;

/** Times in words on the Analytics page (C10). */
class DurationTest extends TestCase
{
    public function test_minutes_become_short_words(): void
    {
        $this->assertSame('under 1 min', Duration::text(0.4));
        $this->assertSame('45 min', Duration::text(45));
        $this->assertSame('1 h', Duration::text(60));
        $this->assertSame('2 h 5 min', Duration::text(125));
        $this->assertSame('1 d 1 h', Duration::text(1500));
        $this->assertSame('2 d', Duration::text(2880));
    }

    public function test_big_totals_are_in_hours(): void
    {
        $this->assertSame('45 min', Duration::hours(45));
        $this->assertSame('3 h', Duration::hours(180));
        $this->assertSame('10,363 h', Duration::hours(10363 * 60));
    }
}
