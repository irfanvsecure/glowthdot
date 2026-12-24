<?php

use App\Support\SiteFixes;
use Illuminate\Database\Migrations\Migration;

/** Every service page's sections in one selling order: see App\Support\SiteFixes::SERVICE_ORDER */
return new class extends Migration
{
    public function up(): void
    {
        SiteFixes::serviceOrder();
    }

    public function down(): void
    {
        // the order is changed back with the MCP reorder_page_sections tool
    }
};
