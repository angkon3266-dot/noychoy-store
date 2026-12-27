<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Site review, 2026-12-27: an account is found by its phone number, and
 * nothing ever checked that the person holding the password also holds the
 * phone. So anyone could register a number that had not ordered yet, and when
 * its real owner later ordered as a guest, her order (name, number, full
 * address) appeared in the stranger's account.
 *
 *  - customers.phone_verified_at: when the number was proven (a reset code
 *    that arrived by SMS). Null = never proven.
 *  - customers.email_verified_at: when the email was proven (Google vouched
 *    for it, or a reset link sent to it was used). Null = never proven.
 *  - orders.placed_signed_in: true = placed by the signed-in account,
 *    false = placed without signing in, null = an order from before this
 *    day on an account that could already sign in. An account that has not
 *    proven its number is shown everything except the `false` ones
 *    (App\Models\Customer::visibleOrders()).
 *
 * The column defaults to false, so an order written by anything other than
 * the checkout (a manual order typed in the admin, an import) counts as "not
 * placed by the account" without that code having to say so.
 *
 * What is already there:
 *  - Every customer who has a password today keeps what she sees today: her
 *    number is marked proven as of the day she joined.
 *  - Orders of customers who can sign in today (a password, or Google) are
 *    set to null, so nothing changes for them.
 *  - Orders of customers who cannot sign in (checkout-only rows, no password
 *    and no Google) stay false: every one of them was placed as a guest. If
 *    such a row is ever given a login by someone who has not proven the
 *    number, those orders stay out of it.
 *
 * Columns are only added (nullable, or with a default), so MySQL does not
 * rebuild anything and existing rows are untouched apart from the updates
 * below.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            if (! Schema::hasColumn('customers', 'phone_verified_at')) {
                $table->timestamp('phone_verified_at')->nullable();
            }
            if (! Schema::hasColumn('customers', 'email_verified_at')) {
                $table->timestamp('email_verified_at')->nullable();
            }
        });

        $added = ! Schema::hasColumn('orders', 'placed_signed_in');

        if ($added) {
            Schema::table('orders', function (Blueprint $table) {
                $table->boolean('placed_signed_in')->nullable()->default(false);
            });
        }

        // Members who joined before today keep seeing every order on their number.
        DB::table('customers')
            ->whereNotNull('password')->where('password', '!=', '')
            ->whereNull('phone_verified_at')
            ->update(['phone_verified_at' => DB::raw('COALESCE(created_at, CURRENT_TIMESTAMP)')]);

        // Only on the run that made the column: a second run must not turn
        // orders placed since then back into "from before".
        if ($added) {
            DB::table('orders')
                ->whereIn('customer_id', fn ($q) => $q->select('id')->from('customers')
                    ->where(fn ($w) => $w
                        ->where(fn ($p) => $p->whereNotNull('password')->where('password', '!=', ''))
                        ->orWhereNotNull('google_id')))
                ->update(['placed_signed_in' => null]);
        }
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            if (Schema::hasColumn('orders', 'placed_signed_in')) {
                $table->dropColumn('placed_signed_in');
            }
        });

        Schema::table('customers', function (Blueprint $table) {
            foreach (['phone_verified_at', 'email_verified_at'] as $column) {
                if (Schema::hasColumn('customers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
