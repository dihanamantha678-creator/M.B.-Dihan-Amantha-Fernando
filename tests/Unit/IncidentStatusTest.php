<?php

namespace Tests\Unit;

use App\Enums\IncidentStatus;
use PHPUnit\Framework\TestCase;

class IncidentStatusTest extends TestCase
{
    public function test_a_report_can_be_verified_or_rejected(): void
    {
        $this->assertTrue(IncidentStatus::Reported->canMoveTo(IncidentStatus::UnderInvestigation));
        $this->assertTrue(IncidentStatus::Reported->canMoveTo(IncidentStatus::Rejected));
    }

    public function test_a_report_cannot_jump_straight_to_closed(): void
    {
        $this->assertFalse(IncidentStatus::Reported->canMoveTo(IncidentStatus::Closed));
    }

    public function test_area_evacuated_can_be_skipped(): void
    {
        $this->assertTrue(IncidentStatus::ResponseDispatched->canMoveTo(IncidentStatus::UnderControl));
        $this->assertTrue(IncidentStatus::ResponseDispatched->canMoveTo(IncidentStatus::AreaEvacuated));
    }

    public function test_closed_and_rejected_are_final(): void
    {
        $this->assertSame([], IncidentStatus::Closed->allowedNext());
        $this->assertSame([], IncidentStatus::Rejected->allowedNext());
        $this->assertFalse(IncidentStatus::Closed->isActive());
        $this->assertFalse(IncidentStatus::Rejected->isActive());
    }

    public function test_there_are_six_stages_plus_rejected(): void
    {
        $this->assertCount(7, IncidentStatus::cases());
        $this->assertCount(5, IncidentStatus::activeCases());
    }

    public function test_under_control_cannot_go_back_to_reported(): void
    {
        $this->assertFalse(IncidentStatus::UnderControl->canMoveTo(IncidentStatus::Reported));
    }

    public function test_track_gives_each_stage_its_place_for_the_progress_bar(): void
    {
        $this->assertCount(6, IncidentStatus::track());
        $this->assertSame(1, IncidentStatus::Reported->step());
        $this->assertSame(2, IncidentStatus::UnderInvestigation->step());
        $this->assertSame(6, IncidentStatus::Closed->step());
        $this->assertNull(IncidentStatus::Rejected->step());
    }
}
