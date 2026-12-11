<?php

namespace App\Providers;

use App\Auth\ContextAwareUserProvider;
use App\Domain\Accounts\SavedProducts;
use App\Domain\Catalog\ProductSearch;
use App\Enums\DbActor;
use App\Http\Middleware\EnsureCustomer;
use App\Models;
use App\Models\User;
use App\Policies\ContentPolicy;
use App\Support\Database\DatabaseContext;
use App\Support\Storefront\DisplayCurrency;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Middleware\RedirectIfAuthenticated;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Number;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Livewire\Livewire;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Console commands, the scheduler, queue workers and tests act as `system`; web requests start with no
        // database context until SetDatabaseContext has identified the user (docs/plan.md v2.1 #7).
        $this->app->singleton(DatabaseContext::class, fn (Application $app) => new DatabaseContext(
            $app->make('db'),
            (string) config('database.default'),
            $app->runningInConsole() ? DbActor::System : null,
        ));

        // One per request (or queued job), so every part of a page shares the category list and wishlist lookup.
        $this->app->scoped(ProductSearch::class);
        $this->app->scoped(SavedProducts::class);
        $this->app->scoped(DisplayCurrency::class);
    }

    public function boot(): void
    {
        // Money and numbers follow the marketplace locale and currency (en_IN, INR by default).
        Number::useLocale((string) config('app.locale'));
        Number::useCurrency((string) config('marketplace.currency'));

        // Behind a TLS-terminating proxy (Render) the request itself looks like plain http, which would make asset and
        // form URLs http and get them blocked as mixed content. An https APP_URL is the operator saying the site is https.
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Model::shouldBeStrict(! $this->app->isProduction());
        Relation::enforceMorphMap(self::morphMap());

        Password::defaults(fn () => Password::min(10)->letters()->numbers()->max(128));

        $this->bootDatabaseContext();

        Livewire::addPersistentMiddleware([EnsureCustomer::class, RedirectIfAuthenticated::class]);

        Auth::provider('eloquent-context', fn (Application $app, array $config) => new ContextAwareUserProvider(
            $app->make('hash'),
            $config['model'],
            $app->make(DatabaseContext::class),
        ));

        // Super-admins may do everything; every other staff action needs its own permission (AC-02).
        Gate::before(fn (User $user) => $user->isSuperAdmin() ? true : null);
        foreach ([Models\Banner::class, Models\CmsPage::class, Models\Faq::class, Models\Announcement::class] as $content) {
            Gate::policy($content, ContentPolicy::class);
        }

        Event::listen(Login::class, fn (Login $event) => $this->recordSignIn($event->user));

        // The public catalog API (docs/plan.md §9.4), including search suggestions as customers type.
        RateLimiter::for('catalog-api', fn (Request $request) => Limit::perMinute(120)->by((string) $request->ip()));
    }

    /** Stamps the last sign-in time and writes it to the audit log, whatever the current database context. */
    private function recordSignIn(mixed $user): void
    {
        if (! $user instanceof User) {
            return;
        }

        $this->app->make(DatabaseContext::class)->asSystem(function () use ($user): void {
            $user->forceFill(['last_login_at' => now()])->saveQuietly();
        });

        activity('auth')->causedBy($user)->performedOn($user)->event('login')->log('Signed in');
    }

    /**
     * Keeps the PostgreSQL session settings in step with DatabaseContext: on every new connection, after a rollback
     * (which undoes settings changed inside the transaction), on sign-in and sign-out during a request, and around
     * every queued job.
     */
    private function bootDatabaseContext(): void
    {
        $context = fn (): DatabaseContext => $this->app->make(DatabaseContext::class);

        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event) use ($context) {
            if ($context()->handles($event->connectionName)) {
                $context()->applyTo($event->connection);
            }
        });

        // A connection opened *before* this listener was registered (during bootstrap, or by a package) would keep no
        // actor for the whole process. Every row-level security policy then evaluates to false, so the first write
        // fails with "new row violates row-level security policy" - which is what `artisan migrate` hit in the
        // settings migration, because it resolves the connection while the framework is still booting.
        foreach ($this->app->make('db')->getConnections() as $name => $connection) {
            if ($context()->handles($name)) {
                $context()->applyTo($connection);
            }
        }
        Event::listen(TransactionRolledBack::class, fn (TransactionRolledBack $event) => $context()->reapply($event->connectionName));

        Event::listen(Login::class, function (Login $event) use ($context) {
            if ($context()->inRequest()) {
                $context()->forUser($event->user);
            }
        });
        Event::listen(Logout::class, function () use ($context) {
            if ($context()->inRequest()) {
                $context()->set(DbActor::Public);
            }
        });

        Event::listen(JobProcessing::class, fn (JobProcessing $event) => $context()->beginJob(spl_object_id($event->job)));
        foreach ([JobProcessed::class, JobExceptionOccurred::class, JobFailed::class] as $finished) {
            Event::listen($finished, fn (JobProcessed|JobExceptionOccurred|JobFailed $event) => $context()->endJob(spl_object_id($event->job)));
        }
    }

    /**
     * Short, stable names stored in polymorphic columns (activity log, media, moderation, notes, notifications)
     * instead of class names.
     *
     * @return array<string, class-string<Model>>
     */
    public static function morphMap(): array
    {
        return [
            'user' => User::class,
            'vendor' => Models\Vendor::class,
            'category' => Models\Category::class,
            'product' => Models\Product::class,
            'product_revision' => Models\ProductRevision::class,
            'quotation' => Models\Quotation::class,
            'quotation_item' => Models\QuotationItem::class,
            'quotation_vendor_request' => Models\QuotationVendorRequest::class,
            'quotation_response' => Models\QuotationResponse::class,
            'quotation_offer' => Models\QuotationOffer::class,
            'quotation_message' => Models\QuotationMessage::class,
            'media' => Models\Media::class,
            'youtube_video' => Models\YoutubeVideo::class,
            'markup_rule' => Models\MarkupRule::class,
            'banner' => Models\Banner::class,
            'cms_page' => Models\CmsPage::class,
            'faq' => Models\Faq::class,
            'announcement' => Models\Announcement::class,
            'contact_enquiry' => Models\ContactEnquiry::class,
            'spam_blocklist_entry' => Models\SpamBlocklistEntry::class,
            'role' => Models\Role::class,
            'permission' => Models\Permission::class,
        ];
    }
}
