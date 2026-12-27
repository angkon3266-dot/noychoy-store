<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'role', 'dashboard_layout'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const ROLES = [
        'admin' => 'Administrator (full access)',
        'manager' => 'Manager (no settings/users)',
        'staff' => 'Staff (orders & call reminders)',
    ];

    /**
     * Routes only an administrator may use, even inside a section the role can
     * otherwise open. The gate (EnsureUserIsAdmin) reads just the section — the
     * first part of the route name — so without this list "orders" handed
     * staff everything filed under orders, and "customers" handed managers the
     * shop's money and its whole customer list. Matched against the route name
     * with Str::is, so a `*` pattern works here too.
     */
    public const ADMIN_ONLY_ROUTES = [
        // Orders gone for good, or several at a stroke, or two folded into
        // one: a slip or a grudge here cannot be put right from the panel.
        // Moving one order to Trash (admin.orders.destroy) stays open.
        'admin.orders.force-delete',
        'admin.orders.bulk-delete',
        'admin.orders.merge',

        // Wallet credit is money the shop owes: topping up one number or a
        // whole list, the cashback rule, and the message that announces it.
        // Looking at the wallets is not on the list.
        'admin.customers.wallets.store',
        'admin.customers.wallets.bulk',
        'admin.customers.wallets.cashback',
        'admin.customers.wallets.template',

        // Reward points are spent like money too.
        'admin.customers.points',

        // The whole customer list leaving the shop as a file, or a file
        // rewriting it.
        'admin.customers.export',
        'admin.customers.import',
        'admin.customers.import.store',

        // The thank-you card's wording goes into every parcel. Printing cards
        // and wording one order's card stay open.
        'admin.orders.card-templates.save',

        // The switch that silences new-order alerts on every device at once.
        'admin.push.toggle',
    ];

    /**
     * Routes every signed-in role may use although their section (`push`) is
     * in nobody's list: putting this device on, or taking it off, new-order
     * alerts. Staff are the people packing those orders, and they got a 403.
     * The store-wide switch (admin.push.toggle) is not here on purpose.
     */
    public const EVERY_ROLE_ROUTES = [
        'admin.push.subscribe',
        'admin.push.unsubscribe',
        'admin.push.test',
    ];

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * May this user call the admin route with this name? The section check
     * the gate always made, plus the two lists above.
     */
    public function canUseRoute(string $routeName): bool
    {
        if ($this->isAdmin()) {
            return true;
        }
        if (Str::is(self::ADMIN_ONLY_ROUTES, $routeName)) {
            return false;
        }
        if (Str::is(self::EVERY_ROLE_ROUTES, $routeName)) {
            return true;
        }

        // admin.products.index → products
        $section = explode('.', Str::after($routeName, 'admin.'))[0];

        return $section === '' || $this->canAccess($section);
    }

    /** Admin sections a given role may access ('*' = everything). */
    public static function sectionsFor(string $role): array
    {
        return match ($role) {
            // `alerts` is the notification bell that every admin page polls —
            // it is chrome, not a section. Leaving it out gave managers and
            // staff a bell that 403'd every 25 seconds and silently swallowed
            // the failure, so they never saw a new order.
            'manager' => ['dashboard', 'alerts', 'products', 'categories', 'collections', 'coupons', 'offers', 'reviews', 'abandoned', 'orders', 'customers', 'suppliers', 'purchase-orders', 'restock', 'media', 'menu', 'profile'],
            'staff' => ['dashboard', 'alerts', 'orders', 'profile'],
            default => ['*'], // admin
        };
    }

    public function canAccess(string $section): bool
    {
        $allowed = static::sectionsFor($this->role);

        return in_array('*', $allowed, true) || in_array($section, $allowed, true);
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            // This admin's own dashboard arrangement — see App\Support\DashboardLayout.
            'dashboard_layout' => 'array',
            // Two-step sign-in (App\Support\TwoStep). The secret shared with
            // the phone is encrypted at rest; the backup codes are hashes,
            // encrypted as well. Neither is fillable — only TwoStep writes them.
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_last_step' => 'integer',
            // Sessions that signed in at or before this are over — see AdminSession.
            'sessions_valid_after' => 'datetime',
        ];
    }

    /** Has this user switched two-step sign-in on (and proved their phone holds the secret)? */
    public function hasTwoStep(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    /**
     * Sign this user out everywhere: every session that has signed in up to
     * now is refused on its next request (App\Http\Middleware\AdminSession),
     * and a new remember-me token means no saved cookie can sign back in.
     * Sessions live in Redis in production and cannot be deleted by user, so
     * the cut-off is kept here instead.
     */
    public function endSessions(): void
    {
        $this->forceFill([
            'sessions_valid_after' => now(),
            'remember_token' => Str::random(60),
        ])->save();
    }
}
