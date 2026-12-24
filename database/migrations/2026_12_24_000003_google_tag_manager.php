<?php

use App\Support\ContentVersion;
use App\Support\Settings;
use Illuminate\Database\Migrations\Migration;

/** Google Tag Manager on every page (setting gtm_id, read by resources/views/layouts/site.blade.php) */
return new class extends Migration
{
    public function up(): void
    {
        if (! Settings::get('gtm_id')) {
            Settings::set('gtm_id', 'GTM-MGS6X3B8');
            ContentVersion::bump();
        }
    }

    public function down(): void
    {
        Settings::set('gtm_id', null);
        ContentVersion::bump();
    }
};
