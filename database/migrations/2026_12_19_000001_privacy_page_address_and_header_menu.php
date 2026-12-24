<?php

use App\Support\SiteFixes;
use Illuminate\Database\Migrations\Migration;

/**
 * The privacy page moves from /privacy-policy-2/ to /privacy-policy/ (301 from the old address, links updated),
 * and Terms of Service leaves the header menu (it stays in the footer). See App\Support\SiteFixes::round2().
 */
return new class extends Migration
{
    public function up(): void
    {
        SiteFixes::round2();
    }

    public function down(): void
    {
        // a rename is undone with the MCP update_page tool, which keeps the redirects right
    }
};
