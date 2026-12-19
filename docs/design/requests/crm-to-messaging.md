# CRM -> messaging: hand inbound STOP / START replies to the CRM opt-out service

**From:** crm module · **To:** messaging (owner of `WhatsAppWebhook`)

## Need
Campaign messages end with "Reply STOP to unsubscribe." The WhatsApp webhook already toggles `contact_points` for students/guardians on STOP/START,
but inquiries (`leads`) and imported `marketing_contacts` are not in `contact_points`, so their STOP would be ignored.

## Request
Where the webhook recognises an inbound opt-out / opt-in keyword (any sender), also call:

```php
app(\App\Services\Crm\OptOutService::class)->handleInbound($fromPhone, $text); // returns 'out' | 'in' | null; safe for unknown numbers
```

It normalises the number (+92), matches leads and marketing contacts of any company with that number, sets `opted_out_at` (STOP) or restores consent (START),
and is idempotent. Wrap it in `report()` so a CRM failure never breaks the webhook.

## Until then
Staff can press "Stop messages" on a contact or inquiry; opted-out people are excluded from every campaign.
