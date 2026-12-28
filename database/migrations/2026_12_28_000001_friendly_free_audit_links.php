<?php

use App\Support\SiteFixes;
use Illuminate\Database\Migrations\Migration;

/** /get-a-free-audit/?goal=… links become /get-a-free-audit/#…: see App\Support\SiteFixes::friendlyAuditLinks */
return new class extends Migration
{
    public function up(): void
    {
        SiteFixes::friendlyAuditLinks();
    }

    public function down(): void
    {
        // each change keeps a section revision: restore_section_revision brings the old links back
    }
};
