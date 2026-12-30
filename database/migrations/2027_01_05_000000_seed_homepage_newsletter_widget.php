<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::table('widgets')->where('type', 'newsletter')->where('where_to_display', 'sidebar')->exists()) {
            return;
        }

        DB::table('widgets')->insert([
            'type'             => 'newsletter',
            'title'            => 'Newsletter',
            'where_to_display' => 'sidebar',
            'display_order'    => 0,
            'is_active'        => true,
            'config'           => json_encode([
                'description'  => 'Get the latest नेपाली news delivered to your inbox.',
                'placeholder'  => 'Your email...',
                'button_label' => 'Subscribe',
                'privacy_note' => 'We respect your privacy. Unsubscribe at any time.',
                'theme'        => 'gradient',
            ]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('widgets')->where('type', 'newsletter')->where('where_to_display', 'sidebar')->delete();
    }
};
