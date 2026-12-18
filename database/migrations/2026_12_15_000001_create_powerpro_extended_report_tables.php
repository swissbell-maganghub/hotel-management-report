<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('powerpro_forecast_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_upload_id')->constrained('report_uploads')->cascadeOnDelete();
            $table->date('forecast_date')->nullable();
            $table->boolean('is_total')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->unsignedInteger('total_room')->default(0);
            $table->unsignedInteger('available_room')->default(0);
            $table->unsignedInteger('saleable_room')->default(0);
            $table->unsignedInteger('room_sold')->default(0);
            $table->unsignedInteger('room_sold_pax')->default(0);
            $table->unsignedInteger('comp_room')->default(0);
            $table->unsignedInteger('hu_room')->default(0);
            $table->unsignedInteger('room_occ')->default(0);
            $table->unsignedInteger('room_occ_pax')->default(0);
            $table->decimal('occ_exc_pct', 8, 2)->default(0);
            $table->decimal('occ_inc_pct', 8, 2)->default(0);
            $table->decimal('avg_room_rate', 18, 2)->default(0);
            $table->decimal('avg_net_room_revenue', 18, 2)->default(0);
            $table->decimal('net_room_revenue', 18, 2)->default(0);
            $table->unsignedInteger('mice_block')->default(0);
            $table->unsignedInteger('exp_arrival_room')->default(0);
            $table->unsignedInteger('exp_arrival_pax')->default(0);
            $table->unsignedInteger('exp_depart_room')->default(0);
            $table->unsignedInteger('exp_depart_pax')->default(0);
            $table->unsignedInteger('last_night_room')->default(0);
            $table->unsignedInteger('last_night_pax')->default(0);
            $table->unsignedInteger('ooo_room')->default(0);
            $table->unsignedInteger('oinv_room')->default(0);
            $table->timestamps();

            $table->index(['report_upload_id', 'sort_order']);
            $table->index('forecast_date');
        });

        Schema::create('powerpro_market_segments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_upload_id')->constrained('report_uploads')->cascadeOnDelete();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->string('segment_code', 30);
            $table->string('segment_name', 150);
            $table->string('group_code', 30)->nullable();
            $table->string('group_name', 120)->nullable();
            $table->unsignedInteger('mtd_room_nights')->default(0);
            $table->unsignedInteger('mtd_pax')->default(0);
            $table->decimal('mtd_room_revenue', 18, 2)->default(0);
            $table->decimal('mtd_avg_room_revenue', 18, 2)->default(0);
            $table->unsignedInteger('ytd_room_nights')->default(0);
            $table->unsignedInteger('ytd_pax')->default(0);
            $table->decimal('ytd_avg_room_revenue', 18, 2)->default(0);
            $table->timestamps();

            $table->index(['report_upload_id', 'sort_order']);
            $table->index('group_code');
        });

        Schema::create('powerpro_fnb_sales_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_upload_id')->constrained('report_uploads')->cascadeOnDelete();
            $table->date('report_date');
            $table->string('period_scope', 10); // today|mtd|ytd
            $table->string('outlet_name', 120);
            $table->string('meal_period', 60)->nullable();
            $table->string('row_type', 20)->default('detail'); // detail|subtotal|grand_total
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->decimal('gross_sales', 18, 2)->default(0);
            $table->decimal('food_sales', 18, 2)->default(0);
            $table->decimal('beverage_sales', 18, 2)->default(0);
            $table->decimal('other_sales', 18, 2)->default(0);
            $table->decimal('food_discount', 18, 2)->default(0);
            $table->decimal('beverage_discount', 18, 2)->default(0);
            $table->decimal('other_discount', 18, 2)->default(0);
            $table->decimal('service_charge', 18, 2)->default(0);
            $table->decimal('tax_amount', 18, 2)->default(0);
            $table->decimal('other_charge', 18, 2)->default(0);
            $table->unsignedInteger('covers')->default(0);
            $table->unsignedInteger('bills')->default(0);
            $table->decimal('avg_food_per_cover', 18, 2)->default(0);
            $table->decimal('avg_beverage_per_cover', 18, 2)->default(0);
            $table->decimal('comp_food', 18, 2)->default(0);
            $table->decimal('comp_beverage', 18, 2)->default(0);
            $table->decimal('comp_other', 18, 2)->default(0);
            $table->timestamps();

            $table->index(['report_upload_id', 'period_scope', 'sort_order'], 'pp_fnb_upload_scope_sort_idx');
            $table->index(['report_date', 'period_scope', 'row_type'], 'pp_fnb_date_scope_row_idx');
        });

        Schema::create('powerpro_pnl_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_upload_id')->constrained('report_uploads')->cascadeOnDelete();
            $table->string('section', 120);
            $table->string('metric_key', 140);
            $table->string('description', 180);
            $table->string('row_type', 20)->default('detail'); // detail|subtotal|grand_total
            $table->string('value_unit', 20)->default('money'); // money|number|percent|currency_usd
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->decimal('mtd_actual', 18, 2)->nullable();
            $table->decimal('mtd_actual_pct', 10, 2)->nullable();
            $table->decimal('mtd_budget', 18, 2)->nullable();
            $table->decimal('mtd_budget_pct', 10, 2)->nullable();
            $table->decimal('mtd_variance', 18, 2)->nullable();
            $table->decimal('mtd_variance_pct', 10, 2)->nullable();
            $table->decimal('mtd_last_year', 18, 2)->nullable();
            $table->decimal('mtd_last_year_pct', 10, 2)->nullable();
            $table->decimal('ytd_actual', 18, 2)->nullable();
            $table->decimal('ytd_actual_pct', 10, 2)->nullable();
            $table->decimal('ytd_budget', 18, 2)->nullable();
            $table->decimal('ytd_budget_pct', 10, 2)->nullable();
            $table->decimal('ytd_variance', 18, 2)->nullable();
            $table->decimal('ytd_variance_pct', 10, 2)->nullable();
            $table->decimal('ytd_last_year', 18, 2)->nullable();
            $table->decimal('ytd_last_year_pct', 10, 2)->nullable();
            $table->timestamps();

            $table->index(['report_upload_id', 'sort_order']);
            $table->index(['report_upload_id', 'metric_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('powerpro_pnl_rows');
        Schema::dropIfExists('powerpro_fnb_sales_rows');
        Schema::dropIfExists('powerpro_market_segments');
        Schema::dropIfExists('powerpro_forecast_rows');
    }
};
