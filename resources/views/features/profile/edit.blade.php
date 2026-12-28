{{-- Feature: Customer profile form.
How it works: Renders editable contact details, verified password changes and photo upload/removal fields. --}}
@section('dashboard-theme', 'dashboard-workspace')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('components.assets', ['feature' => 'profile', 'workspaceTheme' => true])
    <title>Edit profile | MiniMates</title>
</head>
<body class="customer-page dashboard-workspace">
<a class="skip-link" href="#main">Skip to content</a>
<div class="customer-shell">
    @include('components.sidebar')
    <button class="dashboard-nav-backdrop" type="button" aria-label="Close navigation" data-dashboard-backdrop></button>
    <main class="customer-main" id="main">
        @include('components.header')
        <div class="customer-content profile-content">
            <section class="welcome-row">
<div>
<span class="eyebrow">YOUR ACCOUNT</span>
<h1>Edit profile</h1>
<p>Keep your contact information up to date.</p>
</div>
</section>
            <?php if ($message): ?>
<div class="notice profile-success" role="status"><?= mmEscape($message) ?>
</div><?php endif; ?>
            @include('components.form-errors')
            <section class="detail-card profile-card" aria-labelledby="profile-title">
                <h2 id="profile-title">Personal information</h2>
                <p class="profile-audit">Account created: <time datetime="{{ $user->created_at->toIso8601String() }}">{{ $user->created_at->format('M j, Y, g:i a') }}</time>
<br>Last updated: <time datetime="{{ $user->updated_at->toIso8601String() }}">{{ $user->updated_at->format('M j, Y, g:i a') }}</time> (Bangladesh time)</p>
                <form method="post" action="{{ route('profile.update') }}" enctype="multipart/form-data" class="profile-form" data-confirm-when="remove_photo" data-confirm="Remove your profile photo? You can upload it again later.">
@csrf

                    <fieldset class="profile-photo-section">
                        <legend>Profile photo</legend>
                        <div class="profile-photo-preview">
                            <?php if ($user->profile_photo): ?>
                                <img src="{{ $user->photo_url }}" alt="Your current profile photo" width="112" height="112">
                            <?php else: ?>
<span class="profile-photo-placeholder" aria-label="No profile photo"><?= mmIcon('user') ?>
</span><?php endif; ?>
                            <div>
<strong>Your profile picture</strong>
<p>Choose a JPG, PNG or WebP up to 2 MB and 4096 pixels per side. Save changes to upload.</p>
</div>
                        </div>
                        <label>Choose a new photo<input type="file" name="profile_photo" accept="image/jpeg,image/png,image/webp" aria-describedby="photo-help">
</label>
                        <small id="photo-help">Leave this empty to keep your current photo. If saving fails, choose your file again.</small>
                        <?php if ($user->profile_photo): ?>
<label class="profile-photo-remove">
<input type="checkbox" name="remove_photo" value="1"> Remove current photo</label><?php endif; ?>
                    </fieldset>
                    <label>Full name<input type="text" name="name" autocomplete="name" minlength="2" maxlength="100" required value="<?= mmEscape($fields['name']) ?>">
</label>
                    <label>Email address<input type="email" name="email" autocomplete="email" maxlength="150" required value="<?= mmEscape($fields['email']) ?>">
</label>
                    <label>Phone number<input type="tel" name="phone" autocomplete="tel" maxlength="20" required value="<?= mmEscape($fields['phone']) ?>" aria-describedby="phone-help">
<small id="phone-help">Include 7 to 15 digits. For example: +880 1712-345678.</small>
</label>
                    <fieldset>
                        <legend>Change password (optional)</legend>
                        <p id="password-help">Leave both fields blank to keep your current password. Use 8 to 72 bytes for a new password.</p>
                        <label>New password<input type="password" name="new_password" autocomplete="new-password" minlength="8" maxlength="72" aria-describedby="password-help">
</label>
                        <label>Confirm new password<input type="password" name="confirm_password" autocomplete="new-password" minlength="8" maxlength="72">
</label>
                    </fieldset>
                    <label>Current password<input type="password" name="current_password" autocomplete="current-password" aria-describedby="current-password-help">
<small id="current-password-help">Required when changing your email address or password.</small>
</label>
                    <div class="profile-actions">
<button type="submit" class="button button-primary">Save changes</button>
<a href="{{ route('profile.edit') }}" class="button button-outline">Reset changes</a>
</div>
                </form>
            </section>
        </div>
    </main>
</div>
</body>
</html>
