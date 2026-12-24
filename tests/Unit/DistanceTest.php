<?php

namespace Tests\Unit;

use App\Support\Distance;
use PHPUnit\Framework\TestCase;

/** The distance maths behind "Nearest evacuation route" and a route's length (FR-50). */
class DistanceTest extends TestCase
{
    public function test_distance_to_a_line_is_measured_to_its_nearest_part_not_only_its_corners(): void
    {
        // A straight east-west road about 2 km long.
        $road = [[6.0, 80.0], [6.0, 80.018]];

        // 1 km north of its middle: 1 km, though both corners are about 1.4 km away.
        $this->assertEqualsWithDelta(1.0, Distance::toPathKm(6.0 + 1 / 110.574, 80.009, $road), 0.01);
        // On the road itself.
        $this->assertEqualsWithDelta(0.0, Distance::toPathKm(6.0, 80.005, $road), 0.001);
        // Past its east end: the distance to that end.
        $this->assertEqualsWithDelta(Distance::km(6.0, 80.03, 6.0, 80.018), Distance::toPathKm(6.0, 80.03, $road), 0.01);
        // No line at all.
        $this->assertSame(INF, Distance::toPathKm(6.0, 80.0, []));
    }

    public function test_the_length_of_a_line_adds_up_its_pieces(): void
    {
        $line = [[6.0, 80.0], [6.01, 80.0], [6.01, 80.01]];

        $this->assertEqualsWithDelta(
            Distance::km(6.0, 80.0, 6.01, 80.0) + Distance::km(6.01, 80.0, 6.01, 80.01),
            Distance::pathKm($line),
            1e-9,
        );
        $this->assertSame(0.0, Distance::pathKm([[6.0, 80.0]]));
    }
}
