<?php

use App\Support\SiteFixes;
use Illuminate\Database\Migrations\Migration;

/** Hides the home page's "Who we serve" section for now: see App\Support\SiteFixes::HOME_HIDDEN */
return new class extends Migration
{
    public function up(): void
    {
        SiteFixes::hideHomeSections();
    }

    public function down(): void
    {
        // shown again with the MCP toggle_section_visibility tool
    }
};
