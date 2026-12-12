<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Put the wallet line into the templates that already exist (owner,
 * 2026-12-13: "add wallets to my existing templates too").
 *
 * {wallet} (or {wallet_bn} for a Bangla template) goes on its own paragraph
 * straight after {link}, or at the end when there is no {link}. It fills in
 * to nothing for a customer with no credit, so the message reads as before
 * for them. A template that already mentions a wallet fill-in is left alone,
 * and the owner's own wording is never changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('outreach_templates')->get(['id', 'body']) as $t) {
            $body = (string) $t->body;

            if (str_contains($body, '{wallet')) {
                continue;
            }

            // Any Bengali letter makes it a Bangla template.
            $tag = preg_match('/[\x{0980}-\x{09FF}]/u', $body) ? '{wallet_bn}' : '{wallet}';

            $body = str_contains($body, '{link}')
                ? preg_replace('/\{link\}/', "{link}\n\n".$tag, $body, 1)
                : rtrim($body)."\n\n".$tag;

            DB::table('outreach_templates')->where('id', $t->id)->update(['body' => $body, 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        foreach (DB::table('outreach_templates')->get(['id', 'body']) as $t) {
            $body = preg_replace('/\n\n\{wallet(_bn)?\}/', '', (string) $t->body, 1);
            DB::table('outreach_templates')->where('id', $t->id)->update(['body' => $body]);
        }
    }
};
