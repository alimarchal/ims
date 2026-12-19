# CRM -> students: prefill the admission wizard from an inquiry

**From:** crm module · **To:** students (owner of `StudentController::create`, `pages/Students/Create.tsx`)

## Need
"Start admission" on an inquiry (`POST /crm/leads/{lead}/convert`) must open the admission wizard with what the receptionist already typed.
Today the wizard ignores query parameters.

## What CRM already does (works without any change)
- Redirects to `route('students.create', $prefill)` and also flashes `session('crm.prefill')` (same array) and remembers `session('crm.converting_lead')`.
- When the student is saved, the `StudentAdmitted` event is caught by `App\Listeners\Crm\MarkLeadAdmitted`, which marks the inquiry admitted
  (by the remembered lead id, otherwise by matching mobile / e-mail). **No students change is needed for that part.**

## Request (small)
In `StudentController::create` pass the prefill to the page, e.g. `'prefill' => $request->only(['first_name','last_name','mobile','email','branch_id','referral','programs','lead']) ?: session('crm.prefill')`,
and in `Students/Create.tsx` use it as the initial form values (`first_name`, `last_name`, primary mobile contact, e-mail, `branch_id`, `applied_programs` from `programs` (comma-separated uuids), referral text).
Ignore unknown keys; `branch_id` and `programs` must still pass the wizard's normal validation.

## Until then
The wizard opens empty; the inquiry is still marked admitted after saving (phone match).
