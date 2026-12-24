<?php

use App\Support\SiteFixes;
use Illuminate\Database\Migrations\Migration;

/** Copy-paste slips on the service pages: see App\Support\SiteFixes::SERVICE_COPY */
return new class extends Migration
{
    public function up(): void
    {
        SiteFixes::serviceCopy();
    }

    public function down(): void
    {
        // each change keeps a section revision: restore_section_revision brings the old text back
    }
};
