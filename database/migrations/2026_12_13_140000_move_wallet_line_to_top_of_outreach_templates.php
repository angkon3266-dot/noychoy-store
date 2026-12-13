<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wallet credit opens the message (owner, 2026-12-13: "if anybody have any
 * wallet, it should come first like an promotional message then the rest").
 *
 * The composer already puts the wallet line first whatever the template says;
 * this moves the {wallet} / {wallet_bn} tag in the saved templates to the top
 * too, so the template reads the way the message goes out. A template with no
 * wallet tag, or one that already starts with it, is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('outreach_templates')->get(['id', 'body']) as $t) {
            $body = str_replace(["\r\n", "\r"], "\n", (string) $t->body);

            if (! preg_match('/\{wallet(_bn)?\}/', $body, $m) || str_starts_with($body, $m[0])) {
                continue;
            }

            $rest = preg_replace('/[ \t]*\{wallet(_bn)?\}[ \t]*/', '', $body);
            $rest = trim(preg_replace('/\n{3,}/', "\n\n", $rest));

            DB::table('outreach_templates')->where('id', $t->id)
                ->update(['body' => $m[0]."\n\n".$rest, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        // Where the tag sits makes no difference to what goes out.
    }
};
