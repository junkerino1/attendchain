<?php

/** Author: LIM SHEREEN (2509846) | Module: M2 - Attendance Recording & Verification */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('venues', function (Blueprint $table): void {
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius_meters')->nullable();
        });

        Schema::table('attendance_windows', function (Blueprint $table): void {
            $table->decimal('class_latitude', 10, 7)->nullable();
            $table->decimal('class_longitude', 10, 7)->nullable();
            $table->unsignedInteger('geofence_radius_meters')->nullable();
        });

        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->string('check_in_ip', 45)->nullable();
            $table->string('check_in_user_agent', 512)->nullable();
            $table->decimal('check_in_latitude', 10, 7)->nullable();
            $table->decimal('check_in_longitude', 10, 7)->nullable();
            $table->decimal('check_in_location_accuracy_meters', 8, 2)->nullable();
            $table->decimal('distance_from_class_meters', 10, 2)->nullable();
            $table->boolean('is_flagged')->default(false);
            $table->json('flag_reasons')->nullable();
            $table->json('flag_details')->nullable();
            $table->index(['attendance_window_id', 'check_in_ip'], 'm2_records_window_ip_index');
            $table->index(['attendance_window_id', 'is_flagged'], 'm2_records_window_flagged_index');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table): void {
            $table->dropIndex('m2_records_window_flagged_index');
            $table->dropIndex('m2_records_window_ip_index');
            $table->dropColumn([
                'check_in_ip',
                'check_in_user_agent',
                'check_in_latitude',
                'check_in_longitude',
                'check_in_location_accuracy_meters',
                'distance_from_class_meters',
                'is_flagged',
                'flag_reasons',
                'flag_details',
            ]);
        });

        Schema::table('attendance_windows', function (Blueprint $table): void {
            $table->dropColumn([
                'class_latitude',
                'class_longitude',
                'geofence_radius_meters',
            ]);
        });

        Schema::table('venues', function (Blueprint $table): void {
            $table->dropColumn([
                'latitude',
                'longitude',
                'geofence_radius_meters',
            ]);
        });
    }
};
