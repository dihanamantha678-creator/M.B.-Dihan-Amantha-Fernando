<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Links the map places to the rest of the system (FR-47, FR-50):
 * - a shelter or hospital is run by a department (shelters: Disaster Management Centre,
 *   hospitals: Hospitals and Ambulance Services);
 * - an evacuation route is planned by a department and can end at a shelter or hospital.
 *
 * All three links are optional. Removing a department or a place clears the link only:
 * the place or route stays on the map.
 *
 * Places and routes that already exist get the same links as the sample data: hospitals to
 * HEALTH, shelters and routes to DMC, and a route ends at a place when its last point is
 * within 100 m of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('facilities', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('type')->constrained()->nullOnDelete();
        });

        Schema::table('evacuation_routes', function (Blueprint $table) {
            $table->foreignId('department_id')->nullable()->after('id')->constrained()->nullOnDelete();
            $table->foreignId('facility_id')->nullable()->after('department_id')->constrained()->nullOnDelete();
        });

        $this->linkExistingRows();
    }

    private function linkExistingRows(): void
    {
        $health = DB::table('departments')->where('code', 'HEALTH')->value('id');
        $dmc = DB::table('departments')->where('code', 'DMC')->value('id');

        if ($health) {
            DB::table('facilities')->where('type', 'hospital')->update(['department_id' => $health]);
        }
        if ($dmc) {
            DB::table('facilities')->where('type', 'shelter')->update(['department_id' => $dmc]);
            DB::table('evacuation_routes')->update(['department_id' => $dmc]);
        }

        $places = DB::table('facilities')->get(['id', 'latitude', 'longitude']);
        foreach (DB::table('evacuation_routes')->get(['id', 'path']) as $route) {
            $end = collect(json_decode($route->path, true) ?: [])->last();
            if (! $end) {
                continue;
            }
            $nearest = $places
                ->map(fn ($place) => ['id' => $place->id, 'km' => $this->km((float) $end[0], (float) $end[1], (float) $place->latitude, (float) $place->longitude)])
                ->sortBy('km')
                ->first();
            if ($nearest && $nearest['km'] <= 0.1) {
                DB::table('evacuation_routes')->where('id', $route->id)->update(['facility_id' => $nearest['id']]);
            }
        }
    }

    /** Straight-line distance in km (haversine), kept here so the migration never changes. */
    private function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 6371 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public function down(): void
    {
        Schema::table('evacuation_routes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('facility_id');
            $table->dropConstrainedForeignId('department_id');
        });

        Schema::table('facilities', function (Blueprint $table) {
            $table->dropConstrainedForeignId('department_id');
        });
    }
};
