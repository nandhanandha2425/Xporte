<?php

namespace App\Auth;

/**
 * Staff roles and their permissions (docs/plan.md §5 level 2, AC-01, AC-02). Vendors and customers have no roles:
 * their access follows from their account type and ownership of records.
 */
final class Roles
{
    public const string SUPER_ADMIN = 'super_admin';

    public const string ADMIN = 'admin';

    public const string SALES = 'sales';

    public const string CATALOG = 'catalog';

    public const string SUPPORT = 'support';

    /** @return array<string, string> role name => label */
    public static function labels(): array
    {
        return [
            self::SUPER_ADMIN => 'Super admin',
            self::ADMIN => 'Admin',
            self::SALES => 'Quotations manager',
            self::CATALOG => 'Catalog moderator',
            self::SUPPORT => 'Support',
        ];
    }

    /**
     * Permissions granted to each role. Super-admins get everything through Gate::before, so they need none.
     *
     * @return array<string, list<string>>
     */
    public static function permissions(): array
    {
        $all = Permissions::all();

        return [
            self::SUPER_ADMIN => [],
            self::ADMIN => array_values(array_diff($all, [
                Permissions::STAFF_MANAGE, Permissions::ROLES_MANAGE, Permissions::SETTINGS_MANAGE,
            ])),
            self::SALES => [
                Permissions::DASHBOARD_VIEW,
                Permissions::QUOTATIONS_VIEW, Permissions::QUOTATIONS_CREATE, Permissions::QUOTATIONS_UPDATE,
                Permissions::QUOTATIONS_ASSIGN, Permissions::QUOTATIONS_MANAGE_DEADLINES,
                Permissions::QUOTATIONS_ENTER_RESPONSE, Permissions::QUOTATIONS_BUILD_OFFER,
                Permissions::QUOTATIONS_SEND_OFFER, Permissions::QUOTATIONS_RECORD_DECISION,
                Permissions::QUOTATIONS_CLOSE, Permissions::QUOTATIONS_RELAY_MESSAGES,
                Permissions::QUOTATIONS_DOWNLOAD_PDF, Permissions::QUOTATIONS_MARK_SPAM,
                Permissions::FOLLOW_UPS_MANAGE, Permissions::NOTES_VIEW, Permissions::NOTES_CREATE,
                Permissions::CUSTOMERS_VIEW, Permissions::CUSTOMERS_VIEW_CONTACT,
                Permissions::VENDORS_VIEW, Permissions::PRODUCTS_VIEW, Permissions::PRODUCTS_PREVIEW,
                Permissions::PRICING_VIEW_MARGIN, Permissions::MARKUP_RULES_VIEW,
                Permissions::REPORTS_VIEW, Permissions::REPORTS_EXPORT,
            ],
            self::CATALOG => [
                Permissions::DASHBOARD_VIEW,
                Permissions::PRODUCTS_VIEW, Permissions::PRODUCTS_CREATE, Permissions::PRODUCTS_UPDATE,
                Permissions::PRODUCTS_APPROVE, Permissions::PRODUCTS_REJECT, Permissions::PRODUCTS_DEACTIVATE,
                Permissions::PRODUCTS_FEATURE, Permissions::PRODUCTS_DUPLICATE, Permissions::PRODUCTS_PREVIEW,
                Permissions::CATEGORIES_VIEW, Permissions::CATEGORIES_MANAGE,
                Permissions::MODERATION_VIEW, Permissions::MODERATION_REVIEW,
                Permissions::VENDORS_VIEW, Permissions::VENDORS_APPROVE, Permissions::VENDORS_REVIEW_CHANGES,
                Permissions::NOTES_VIEW, Permissions::NOTES_CREATE,
            ],
            self::SUPPORT => [
                Permissions::DASHBOARD_VIEW,
                Permissions::QUOTATIONS_VIEW, Permissions::CUSTOMERS_VIEW, Permissions::VENDORS_VIEW,
                Permissions::PRODUCTS_VIEW, Permissions::ENQUIRIES_VIEW, Permissions::ENQUIRIES_MANAGE,
                Permissions::CONTENT_VIEW, Permissions::CONTENT_MANAGE, Permissions::NOTES_VIEW,
            ],
        ];
    }
}
