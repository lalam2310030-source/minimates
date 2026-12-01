# Feature: Password hashing

How it works: `User` uses the `HashesPasswords` trait, which enables Laravel's
native `hashed` cast for the `password` attribute.

## Read the flow in this order

1. **Registration:** `RegistrationController::register()` passes validated input to `User::create()`.
2. **Hashing setting:** `app/Features/Auth/Concerns/HashesPasswords.php` returns `['password' => 'hashed']` from `casts()`.
3. **Actual conversion:** Laravel's `HasAttributes::castAttributeAsHashedString()` calls `Hash::make()` when plaintext is assigned. The database receives the resulting hash. Existing valid hashes are kept rather than hashed twice.
4. **Password changes:** `UpdateProfile::handle()` verifies the current password with `Hash::check()`, then assigns the new password to `User`. The same cast handles that assignment.
5. **Login:** `Auth::attempt()` uses Laravel's user provider to verify the submitted password against the stored hash. It does not decrypt the hash.

`app/Rules/PasswordBytes.php` is a separate validation rule. It checks bcrypt's
72-byte limit and null characters; it does not perform hashing.

The installed framework implementation can be inspected at
`vendor/laravel/framework/src/Illuminate/Database/Eloquent/Concerns/HasAttributes.php`.
Do not edit vendor code. Hashing behavior belongs in Laravel; the feature trait
makes the project's choice visible and keeps registration/profile changes consistent.

`tests/Feature/Auth/PasswordHashingTest.php` verifies that plaintext is absent from
the database and that an existing valid hash is not hashed a second time.
