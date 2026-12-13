<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A ready-made Bangla template for wallet offers, in the owner's own shape
 * (2026-12-13):
 *
 *   🎁 আপনি Noychoy ওয়ালেটে ৳500 পেয়েছেন। মেয়াদ ৩০ দিন।   ← {wallet_bn}
 *   এই নম্বর দিয়ে অর্ডার করলে টাকাটা নিজে থেকেই কেটে যাবে।
 *
 *   এখনই আমাদের প্রোডাক্ট এক্সপ্লোর করুন 👇
 *   …the attached collections / products…                   ← {link}
 *
 * Added once, at the end of the list; the owner can edit or delete it.
 */
return new class extends Migration
{
    private const NAME = 'ওয়ালেট অফার (বাংলা)';

    public function up(): void
    {
        if (DB::table('outreach_templates')->where('name', self::NAME)->exists()) {
            return;
        }

        DB::table('outreach_templates')->insert([
            'name' => self::NAME,
            'body' => "{wallet_bn}\n\nএখনই আমাদের প্রোডাক্ট এক্সপ্লোর করুন 👇\n\n{link}",
            'position' => (int) DB::table('outreach_templates')->max('position') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('outreach_templates')->where('name', self::NAME)->delete();
    }
};
