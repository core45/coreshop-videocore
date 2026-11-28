<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The shared CoreShop content schema, reduced to the columns the package reads: users, webinars, parts and
 * elements with their translations, the user_webinar enrolment pivot, posts and products.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password')->default('');
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('webinars', function (Blueprint $table): void {
            $table->id();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('webinar_translations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('webinar_id');
            $table->string('locale')->index();
            $table->string('name');
            $table->longText('iframe')->nullable();
        });

        Schema::create('webinar_parts', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('webinar_id');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('webinar_part_translations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('webinar_part_id');
            $table->string('locale')->index();
            $table->string('name');
            $table->longText('iframe')->nullable();
        });

        Schema::create('webinar_part_elements', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('webinar_part_id');
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
        Schema::create('webinar_part_element_translations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('webinar_part_element_id');
            $table->string('locale')->index();
            $table->string('name');
            $table->longText('iframe')->nullable();
        });

        Schema::create('user_webinar', function (Blueprint $table): void {
            $table->boolean('access_denied')->default(false);
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('webinar_id');
            $table->unsignedBigInteger('order_id')->default(0);
        });

        Schema::create('posts', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        Schema::create('post_translations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('post_id');
            $table->string('locale')->index();
            $table->string('title');
            $table->longText('video')->nullable();
        });

        Schema::create('products', function (Blueprint $table): void {
            $table->id();
            $table->timestamps();
        });
        Schema::create('product_translations', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->string('locale')->index();
            $table->string('name');
            $table->longText('video')->nullable();
        });
    }
};
