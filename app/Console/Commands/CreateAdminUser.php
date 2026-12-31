<?php

namespace App\Console\Commands;

use App\Features\AdminAuth\WindowsConsolePassword;
use App\Models\User;
use App\Rules\PasswordBytes;
use App\Rules\PhoneNumber;
use Illuminate\Console\Command;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\Console\Input\StreamableInputInterface;
use Symfony\Component\Console\Question\Question;

class CreateAdminUser extends Command
{
    protected $signature = 'minimates:admin-create';

    protected $description = 'Provision a new administrator through a trusted interactive terminal';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Administrator provisioning requires an interactive trusted terminal.');

            return self::FAILURE;
        }
        $name = $this->ask('Administrator name');
        $email = $this->ask('Administrator email');
        // Phone is mandatory in the existing users schema; never invent a contact value.
        $phone = $this->ask('Administrator phone');
        try {
            $password = $this->passwordQuestion('Administrator password');
            $confirmation = $this->passwordQuestion('Confirm administrator password');
        } catch (\RuntimeException) {
            $this->error('Secure hidden input is unavailable. Use a terminal that supports hidden password entry.');

            return self::FAILURE;
        }
        $validator = Validator::make([
            'name' => is_string($name) ? trim($name) : $name,
            'email' => is_string($email) ? strtolower(trim($email)) : $email,
            'phone' => $phone,
            'password' => $password, 'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'min:2', 'max:100', 'not_regex:/[\x00-\x1F\x7F]/'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')],
            'phone' => ['bail', 'required', 'string', 'max:20', new PhoneNumber],
            'password' => ['bail', 'required', 'string', 'confirmed', Password::min(12)->mixedCase()->numbers()->symbols(), new PasswordBytes],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }
        $data = $validator->validated();
        try {
            User::create([
                'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'],
                'password' => Hash::make($data['password']), 'account_type' => 'admin',
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->error('That email is already registered. Existing accounts are never promoted.');

            return self::FAILURE;
        }
        $this->info('Administrator created successfully. Sign in through the Administration Portal.');

        return self::SUCCESS;
    }

    private function passwordQuestion(string $prompt): mixed
    {
        $scriptedInput = $this->input instanceof StreamableInputInterface && is_resource($this->input->getStream());
        if (PHP_OS_FAMILY === 'Windows' && ! $this->laravel->runningUnitTests() && ! $scriptedInput) {
            return $this->laravel->make(WindowsConsolePassword::class)->read($prompt);
        }
        $question = (new Question($prompt))->setHidden(true)->setHiddenFallback(false)->setTrimmable(false);

        return $this->output->askQuestion($question);
    }
}
