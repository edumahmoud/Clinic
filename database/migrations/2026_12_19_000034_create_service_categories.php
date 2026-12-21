<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A clinic sorts its own services, without waiting for a release.
 *
 * Dental work is not one list: a patient looks for «تقويم» or «تجميل», and the centre
 * decides what it offers and in what order. The categories belong to the provider, so
 * two clinics can name the same idea differently, and a service points at one of them.
 * The column is nullable: a service filed under nothing is still a service.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_categories', function (Blueprint $table): void {
            $table->char('id', 36)->primary();
            $table->char('provider_id', 36);
            $table->string('name', 120);
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->dateTime('created_at', 6)->nullable();
            $table->dateTime('updated_at', 6)->nullable();

            $table->unique(['provider_id', 'id'], 'service_categories_provider_id_id_unique');
            $table->unique(['provider_id', 'name'], 'service_categories_provider_name_unique');
            $table->foreign('provider_id', 'service_categories_provider_foreign')
                ->references('id')
                ->on('providers')
                ->restrictOnDelete();
        });

        Schema::table('provider_services', function (Blueprint $table): void {
            $table->char('category_id', 36)->nullable()->after('service_code');

            // The listing reads services by category, so the pair is indexed rather than
            // the column on its own.
            $table->index(['provider_id', 'category_id'], 'provider_services_category_index');
            $table->foreign('category_id', 'provider_services_category_foreign')
                ->references('id')
                ->on('service_categories')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('provider_services', function (Blueprint $table): void {
            $table->dropForeign('provider_services_category_foreign');
            $table->dropIndex('provider_services_category_index');
            $table->dropColumn('category_id');
        });

        Schema::dropIfExists('service_categories');
    }
};
