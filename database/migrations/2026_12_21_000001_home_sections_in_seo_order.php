<?php

use App\Support\SiteFixes;
use Illuminate\Database\Migrations\Migration;

/** The home page's sections in the order of the SEO review: see App\Support\SiteFixes::HOME_ORDER */
return new class extends Migration
{
    public function up(): void
    {
        SiteFixes::homeOrder();
    }

    public function down(): void
    {
        // the order is changed back with the MCP reorder_page_sections tool
    }
};
