# CRM -> ui: dedicated navigation icons

**From:** crm module · **To:** ui (owner of `resources/js/lib/icons.ts`)

The CRM nav reuses existing icon keys (`inbox` for Inquiries, `schedule` for Appointments, `reminders` for Campaigns, `students` for Contacts).
Please add dedicated keys `inquiries`, `appointments`, `campaigns`, `contacts` (megaphone / calendar-clock / send / contact-round in lucide) and tell crm to switch `config/modules/crm.php`.
Nothing is broken without them.
