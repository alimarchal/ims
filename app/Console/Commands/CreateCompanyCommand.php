<?php

namespace App\Console\Commands;

use App\Actions\CreateCompanyWithDefaults;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/** Onboard another institute (tenant) with its head-office branch and owner. */
class CreateCompanyCommand extends Command
{
    protected $signature = 'ims:company:create
        {--name= : Institute name}
        {--short-name= : Short name / code used in numbers, e.g. MCSIT}
        {--city=}
        {--phone=}
        {--branch-name=Head Office}
        {--branch-code=HO}
        {--owner-name=}
        {--owner-email=}
        {--with-catalog : Also load the DEMO technical course catalogue (courses, programmes, sample fees, typed rooms)}
        {--owner-password= : Leave empty to be asked (or a random temporary password with --no-interaction)}';

    protected $description = 'Create an institute with its head-office branch, owner user and default settings';

    public function handle(CreateCompanyWithDefaults $create): int
    {
        $interactive = $this->input->isInteractive();
        $ask = fn (string $opt, string $label, bool $required = true) => $this->option($opt) ?: ($interactive ? text($label, required: $required) : null);

        $data = [
            'name' => $ask('name', 'Institute name'),
            'short_name' => $ask('short-name', 'Short name (e.g. MCSIT)', false),
            'city' => $this->option('city'),
            'phone' => $this->option('phone'),
            'branch_name' => $this->option('branch-name'),
            'branch_code' => $this->option('branch-code'),
            'owner_name' => $ask('owner-name', 'Owner full name'),
            'owner_email' => $ask('owner-email', 'Owner e-mail'),
            'with_catalog' => (bool) $this->option('with-catalog'),
        ];

        $password = $this->option('owner-password') ?: ($interactive ? password('Owner password (min 8)', required: true) : null);
        $temporary = $password === null;
        $data['owner_password'] = $password ?? Str::password(12, symbols: false);
        $data['owner_password_is_temporary'] = $temporary;

        foreach (['name', 'owner_name', 'owner_email'] as $required) {
            if (empty($data[$required])) {
                $this->error("--{$required} is required.");

                return self::INVALID;
            }
        }

        try {
            $result = $create($data);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                $this->error(implode(' ', $messages));
            }

            return self::FAILURE;
        }

        $this->info("Institute \"{$result['company']->name}\" created (branch {$result['branch']->code}, owner {$result['owner']->email}).");

        if ($temporary) {
            $this->warn("Temporary owner password: {$data['owner_password']} (must be changed at first sign-in)");
        }

        return self::SUCCESS;
    }
}
