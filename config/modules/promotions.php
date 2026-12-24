<?php

/*
 | Offers & coupons: campaign offers on top of billing discount schemes, printable/digital coupon cards, live "Send offer",
 | redemption at enrolment and the performance report (docs/guides/promotions.md).
 */
return [
    'label' => ['en' => 'Offers & coupons', 'ur' => 'آفرز اور کوپن'],

    'permissions' => [
        'promotions.view' => ['en' => 'View offers, coupons and the promotions report', 'ur' => 'آفرز، کوپن اور رپورٹ دیکھیں'],
        'promotions.manage' => ['en' => 'Create and edit offers, make coupons and cards', 'ur' => 'آفرز بنائیں / ترمیم کریں، کوپن اور کارڈ بنائیں'],
        'promotions.send' => ['en' => 'Send an offer to students and inquiries', 'ur' => 'طلبہ اور انکوائریوں کو آفر بھیجیں'],
    ],

    'roles' => [
        'owner' => ['*'],
        'head_office_admin' => ['promotions.*'],
        'branch_manager' => ['promotions.*'],
        'receptionist' => ['promotions.view', 'promotions.send'],
    ],

    'nav' => [
        ['group' => 'fees', 'key' => 'promotions', 'label' => ['en' => 'Offers & coupons', 'ur' => 'آفرز اور کوپن'], 'href' => '/promotions', 'icon' => 'discounts', 'permission' => 'promotions.view', 'order' => 15],
    ],
];
