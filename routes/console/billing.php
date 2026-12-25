<?php

use App\Support\Schedule\OncePerDay;

// Billing / enrolment daily jobs, in this order. All idempotent.
OncePerDay::command('ims:enrollments:progress', '00:20');
OncePerDay::command('ims:invoices:issue-due', '00:30');
OncePerDay::command('ims:invoices:apply-late-fees', '01:10');
