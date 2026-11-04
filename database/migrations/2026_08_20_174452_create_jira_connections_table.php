<?php

declare(strict_types = 1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('jira_connections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('connected_by_user_id');
            $table->string('site_url');
            $table->string('email');
            $table->text('api_token');
            $table->string('story_points_field_id')->nullable();
            $table->timestamps();

            $table->index('connected_by_user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jira_connections');
    }
};
