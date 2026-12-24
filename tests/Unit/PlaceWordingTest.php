<?php

namespace Tests\Unit;

use App\Models\Incident;
use App\Support\Distance;
use PHPUnit\Framework\TestCase;

/** How places and distances read on the pages. */
class PlaceWordingTest extends TestCase
{
    public function test_in_is_added_only_when_the_note_does_not_start_with_a_place_word(): void
    {
        $this->assertSame('in Kollupitiya, Colombo', (new Incident(['location_note' => 'Kollupitiya', 'district' => 'Colombo']))->wherePhrase());
        $this->assertSame('near the galle fort, Galle', (new Incident(['location_note' => 'near the galle fort', 'district' => 'Galle']))->wherePhrase());
        $this->assertSame('Next to the bus stand, Galle', (new Incident(['location_note' => 'Next to the bus stand', 'district' => 'Galle']))->wherePhrase());
        $this->assertSame('in Galle', (new Incident(['location_note' => null, 'district' => 'Galle']))->wherePhrase());
        // "Inside" starts with "in", but "Ingiriya" is a town, not a place word.
        $this->assertSame('in Ingiriya junction, Kalutara', (new Incident(['location_note' => 'Ingiriya junction', 'district' => 'Kalutara']))->wherePhrase());
    }

    public function test_short_distances_do_not_read_as_zero(): void
    {
        $this->assertSame('under 100 m', Distance::text(0.0));
        $this->assertSame('400 m', Distance::text(0.43));
        $this->assertSame('3.2 km', Distance::text(3.24));
    }
}
