<?php

namespace App\Auth;

/**
 * The permission catalogue (docs/plan.md §5 level 2). Every admin action has its own permission (AC-02); policies
 * and Filament pages refer to these constants only. `php artisan app:sync-permissions` writes them to the database.
 */
final class Permissions
{
    // Dashboard
    public const string DASHBOARD_VIEW = 'dashboard.view';

    // Vendors
    public const string VENDORS_VIEW = 'vendors.view';

    public const string VENDORS_CREATE = 'vendors.create';

    public const string VENDORS_UPDATE = 'vendors.update';

    public const string VENDORS_APPROVE = 'vendors.approve';

    public const string VENDORS_REJECT = 'vendors.reject';

    public const string VENDORS_SUSPEND = 'vendors.suspend';

    public const string VENDORS_VERIFY = 'vendors.verify';

    public const string VENDORS_INVITE = 'vendors.invite';

    public const string VENDORS_REVIEW_CHANGES = 'vendors.review_changes';

    public const string VENDORS_VIEW_CONTACT = 'vendors.view_contact';

    // Customers
    public const string CUSTOMERS_VIEW = 'customers.view';

    public const string CUSTOMERS_UPDATE = 'customers.update';

    public const string CUSTOMERS_SUSPEND = 'customers.suspend';

    public const string CUSTOMERS_VIEW_CONTACT = 'customers.view_contact';

    // Products
    public const string PRODUCTS_VIEW = 'products.view';

    public const string PRODUCTS_CREATE = 'products.create';

    public const string PRODUCTS_UPDATE = 'products.update';

    public const string PRODUCTS_APPROVE = 'products.approve';

    public const string PRODUCTS_REJECT = 'products.reject';

    public const string PRODUCTS_DEACTIVATE = 'products.deactivate';

    public const string PRODUCTS_FEATURE = 'products.feature';

    public const string PRODUCTS_DUPLICATE = 'products.duplicate';

    public const string PRODUCTS_PREVIEW = 'products.preview';

    // Categories
    public const string CATEGORIES_VIEW = 'categories.view';

    public const string CATEGORIES_MANAGE = 'categories.manage';

    // Moderation
    public const string MODERATION_VIEW = 'moderation.view';

    public const string MODERATION_REVIEW = 'moderation.review';

    // Quotations
    public const string QUOTATIONS_VIEW = 'quotations.view';

    public const string QUOTATIONS_CREATE = 'quotations.create';

    public const string QUOTATIONS_UPDATE = 'quotations.update';

    public const string QUOTATIONS_ASSIGN = 'quotations.assign';

    public const string QUOTATIONS_MANAGE_DEADLINES = 'quotations.manage_deadlines';

    public const string QUOTATIONS_ENTER_RESPONSE = 'quotations.enter_response';

    public const string QUOTATIONS_BUILD_OFFER = 'quotations.build_offer';

    public const string QUOTATIONS_SEND_OFFER = 'quotations.send_offer';

    public const string QUOTATIONS_OVERRIDE_RULES = 'quotations.override_rules';

    public const string QUOTATIONS_OVERRIDE_TAX = 'quotations.override_tax';

    public const string QUOTATIONS_RECORD_DECISION = 'quotations.record_decision';

    public const string QUOTATIONS_CLOSE = 'quotations.close';

    public const string QUOTATIONS_RELAY_MESSAGES = 'quotations.relay_messages';

    public const string QUOTATIONS_DOWNLOAD_PDF = 'quotations.download_pdf';

    public const string QUOTATIONS_MARK_SPAM = 'quotations.mark_spam';

    public const string FOLLOW_UPS_MANAGE = 'follow_ups.manage';

    // Internal notes
    public const string NOTES_VIEW = 'notes.view';

    public const string NOTES_CREATE = 'notes.create';

    // Pricing
    public const string PRICING_VIEW_MARGIN = 'pricing.view_margin';

    public const string MARKUP_RULES_VIEW = 'markup_rules.view';

    public const string MARKUP_RULES_MANAGE = 'markup_rules.manage';

    // Spam
    public const string SPAM_VIEW = 'spam.view';

    public const string SPAM_MANAGE = 'spam.manage';

    // Content
    public const string CONTENT_VIEW = 'content.view';

    public const string CONTENT_MANAGE = 'content.manage';

    public const string ENQUIRIES_VIEW = 'enquiries.view';

    public const string ENQUIRIES_MANAGE = 'enquiries.manage';

    // Reports
    public const string REPORTS_VIEW = 'reports.view';

    public const string REPORTS_EXPORT = 'reports.export';

    // Administration
    public const string SETTINGS_MANAGE = 'settings.manage';

    public const string STAFF_VIEW = 'staff.view';

    public const string STAFF_MANAGE = 'staff.manage';

    public const string ROLES_MANAGE = 'roles.manage';

    public const string ACTIVITY_LOG_VIEW = 'activity_log.view';

    /** @return array<string, array{label: string, group: string}> permission name => definition */
    public static function definitions(): array
    {
        return [
            self::DASHBOARD_VIEW => ['label' => 'View the admin dashboard', 'group' => 'Dashboard'],
            self::VENDORS_VIEW => ['label' => 'View vendors', 'group' => 'Vendors'],
            self::VENDORS_CREATE => ['label' => 'Create vendors', 'group' => 'Vendors'],
            self::VENDORS_UPDATE => ['label' => 'Edit vendors', 'group' => 'Vendors'],
            self::VENDORS_APPROVE => ['label' => 'Approve vendor applications', 'group' => 'Vendors'],
            self::VENDORS_REJECT => ['label' => 'Reject vendor applications', 'group' => 'Vendors'],
            self::VENDORS_SUSPEND => ['label' => 'Suspend and reinstate vendors', 'group' => 'Vendors'],
            self::VENDORS_VERIFY => ['label' => 'Grant the verified badge', 'group' => 'Vendors'],
            self::VENDORS_INVITE => ['label' => 'Invite vendors', 'group' => 'Vendors'],
            self::VENDORS_REVIEW_CHANGES => ['label' => 'Review vendor profile changes', 'group' => 'Vendors'],
            self::VENDORS_VIEW_CONTACT => ['label' => 'Reveal vendor contact details', 'group' => 'Vendors'],
            self::CUSTOMERS_VIEW => ['label' => 'View customers', 'group' => 'Customers'],
            self::CUSTOMERS_UPDATE => ['label' => 'Edit customers', 'group' => 'Customers'],
            self::CUSTOMERS_SUSPEND => ['label' => 'Suspend and reinstate customers', 'group' => 'Customers'],
            self::CUSTOMERS_VIEW_CONTACT => ['label' => 'Reveal customer contact details', 'group' => 'Customers'],
            self::PRODUCTS_VIEW => ['label' => 'View products', 'group' => 'Products'],
            self::PRODUCTS_CREATE => ['label' => 'Add products for a vendor', 'group' => 'Products'],
            self::PRODUCTS_UPDATE => ['label' => 'Edit products', 'group' => 'Products'],
            self::PRODUCTS_APPROVE => ['label' => 'Approve product revisions', 'group' => 'Products'],
            self::PRODUCTS_REJECT => ['label' => 'Reject product revisions', 'group' => 'Products'],
            self::PRODUCTS_DEACTIVATE => ['label' => 'Deactivate products', 'group' => 'Products'],
            self::PRODUCTS_FEATURE => ['label' => 'Feature products on the home page', 'group' => 'Products'],
            self::PRODUCTS_DUPLICATE => ['label' => 'Duplicate products', 'group' => 'Products'],
            self::PRODUCTS_PREVIEW => ['label' => 'Preview product revisions', 'group' => 'Products'],
            self::CATEGORIES_VIEW => ['label' => 'View categories', 'group' => 'Categories'],
            self::CATEGORIES_MANAGE => ['label' => 'Create, edit and delete categories', 'group' => 'Categories'],
            self::MODERATION_VIEW => ['label' => 'View the moderation queue', 'group' => 'Moderation'],
            self::MODERATION_REVIEW => ['label' => 'Clear, reject or redact flagged content', 'group' => 'Moderation'],
            self::QUOTATIONS_VIEW => ['label' => 'View quotations', 'group' => 'Quotations'],
            self::QUOTATIONS_CREATE => ['label' => 'Create quotations for customers', 'group' => 'Quotations'],
            self::QUOTATIONS_UPDATE => ['label' => 'Edit quotation details', 'group' => 'Quotations'],
            self::QUOTATIONS_ASSIGN => ['label' => 'Send briefs to vendors', 'group' => 'Quotations'],
            self::QUOTATIONS_MANAGE_DEADLINES => ['label' => 'Extend vendor deadlines and withdraw requests', 'group' => 'Quotations'],
            self::QUOTATIONS_ENTER_RESPONSE => ['label' => 'Enter vendor responses on their behalf', 'group' => 'Quotations'],
            self::QUOTATIONS_BUILD_OFFER => ['label' => 'Build offers', 'group' => 'Quotations'],
            self::QUOTATIONS_SEND_OFFER => ['label' => 'Send offers to customers', 'group' => 'Quotations'],
            self::QUOTATIONS_OVERRIDE_RULES => ['label' => 'Override quotation rules with a reason', 'group' => 'Quotations'],
            self::QUOTATIONS_OVERRIDE_TAX => ['label' => 'Override the suggested GST treatment', 'group' => 'Quotations'],
            self::QUOTATIONS_RECORD_DECISION => ['label' => 'Record a customer\'s acceptance or rejection', 'group' => 'Quotations'],
            self::QUOTATIONS_CLOSE => ['label' => 'Complete or cancel quotations', 'group' => 'Quotations'],
            self::QUOTATIONS_RELAY_MESSAGES => ['label' => 'Send and relay quotation messages', 'group' => 'Quotations'],
            self::QUOTATIONS_DOWNLOAD_PDF => ['label' => 'Download offer PDFs', 'group' => 'Quotations'],
            self::QUOTATIONS_MARK_SPAM => ['label' => 'Mark quotations as spam', 'group' => 'Quotations'],
            self::FOLLOW_UPS_MANAGE => ['label' => 'Plan and complete follow-ups', 'group' => 'Quotations'],
            self::NOTES_VIEW => ['label' => 'View internal notes', 'group' => 'Internal notes'],
            self::NOTES_CREATE => ['label' => 'Add internal notes', 'group' => 'Internal notes'],
            self::PRICING_VIEW_MARGIN => ['label' => 'See vendor prices and margins', 'group' => 'Pricing'],
            self::MARKUP_RULES_VIEW => ['label' => 'View markup rules', 'group' => 'Pricing'],
            self::MARKUP_RULES_MANAGE => ['label' => 'Create and edit markup rules', 'group' => 'Pricing'],
            self::SPAM_VIEW => ['label' => 'View possible spam and the blocklist', 'group' => 'Spam'],
            self::SPAM_MANAGE => ['label' => 'Manage the blocklist', 'group' => 'Spam'],
            self::CONTENT_VIEW => ['label' => 'View banners, pages, FAQs and announcements', 'group' => 'Content'],
            self::CONTENT_MANAGE => ['label' => 'Edit banners, pages, FAQs and announcements', 'group' => 'Content'],
            self::ENQUIRIES_VIEW => ['label' => 'Read contact form enquiries', 'group' => 'Content'],
            self::ENQUIRIES_MANAGE => ['label' => 'Handle contact form enquiries', 'group' => 'Content'],
            self::REPORTS_VIEW => ['label' => 'View reports', 'group' => 'Reports'],
            self::REPORTS_EXPORT => ['label' => 'Export reports to CSV', 'group' => 'Reports'],
            self::SETTINGS_MANAGE => ['label' => 'Change marketplace settings', 'group' => 'Administration'],
            self::STAFF_VIEW => ['label' => 'View staff accounts', 'group' => 'Administration'],
            self::STAFF_MANAGE => ['label' => 'Create and edit staff accounts', 'group' => 'Administration'],
            self::ROLES_MANAGE => ['label' => 'Edit roles and their permissions', 'group' => 'Administration'],
            self::ACTIVITY_LOG_VIEW => ['label' => 'View the activity log', 'group' => 'Administration'],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::definitions());
    }
}
