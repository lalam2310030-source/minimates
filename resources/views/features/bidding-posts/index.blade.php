{{-- Feature: Bidding posts / Forms and history.
How it works: Renders create/edit fields, owned post history and eligible close/cancel/reopen controls. --}}
@section('dashboard-theme', 'dashboard-workspace')
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    @include('components.assets', ['feature' => 'bidding-posts', 'workspaceTheme' => true])
    <title>My bidding posts | MiniMates</title>
</head>
<body class="customer-page dashboard-workspace">
<a class="skip-link" href="#main">Skip to content</a>
<div class="customer-shell">
    @include('components.sidebar')
    <button class="dashboard-nav-backdrop" type="button" aria-label="Close navigation" data-dashboard-backdrop></button>
    <main class="customer-main" id="main">
        @include('components.header')
        <div class="customer-content">
            <section class="welcome-row">
<div>
<span class="eyebrow">YOUR SERVICE REQUESTS</span>
<h1>My bidding posts</h1>
<p>Describe the work, set your budget, and manage your requests.</p>
</div>
</section>
            <?php if ($message): ?>
<div class="notice" role="status"><?= mmEscape($message) ?>
</div><?php endif; ?>
            @include('components.form-errors')
            <section class="detail-card bidding-section" id="post-form" aria-labelledby="post-form-title">
                <h2 id="post-form-title"><?= $editId ? 'Edit post #' . $editId : 'Create a bidding post' ?>
</h2>
                <p>Budgets are in BDT. Dates and deadlines use Bangladesh time (UTC+6). Providers can submit proposals on open, unexpired requests.</p>
                <form method="post" action="{{ route('bidding-posts.store') }}" class="bidding-form">
@csrf

                    <input type="hidden" name="action" value="save">
                    <input type="hidden" name="post_id" value="<?= $editId ?? '' ?>">
                    <label class="bidding-wide">Post title<input name="title" required minlength="5" maxlength="150" value="<?= mmEscape($fields['title']) ?>" placeholder="e.g. Deep cleaning for a two-bedroom apartment">
</label>
                    <label>Service category<select name="category" required>
<option value="">Choose a category</option><?php foreach ($categories as $key => $label): ?>
<option value="<?= mmEscape($key) ?>" <?= $fields['category'] === $key ? 'selected' : '' ?>><?= mmEscape($label) ?>
</option><?php endforeach; ?>
</select>
</label>
                    <label>Service location<input name="location" required minlength="3" maxlength="255" value="<?= mmEscape($fields['location']) ?>" placeholder="Area and city">
</label>
                    <fieldset class="bidding-wide"><legend>Nearby discovery location (optional)</legend>
                        <p>Enter a broad public area and, deliberately, your chosen service coordinates to help providers find this request. Providers see the public area and rounded distance, not these coordinates. Leave coordinates blank if you prefer area matching. Keep personal details and exact addresses out of public titles and descriptions.</p>
                        <label>Public service area<input name="public_service_area" minlength="3" maxlength="255" value="{{ is_scalar($fields['public_service_area']) ? $fields['public_service_area'] : '' }}" placeholder="e.g. Dhanmondi, Dhaka"></label>
                        <label>Service latitude<input type="number" name="service_latitude" min="-90" max="90" step="any" value="{{ is_scalar($fields['service_latitude']) ? $fields['service_latitude'] : '' }}"></label>
                        <label>Service longitude<input type="number" name="service_longitude" min="-180" max="180" step="any" value="{{ is_scalar($fields['service_longitude']) ? $fields['service_longitude'] : '' }}"></label>
                        <p>Clear both coordinates to remove them while this post is editable. No browser location permission is required.</p>
                    </fieldset>
                    <label class="bidding-wide">Describe the work<textarea name="description" required minlength="20" maxlength="10000" rows="5"><?= mmEscape($fields['description']) ?>
</textarea>
</label>
                    <label>Minimum budget (BDT)<input type="number" name="budget_min" min="0.01" max="99999999.99" step="0.01" required value="<?= mmEscape($fields['budget_min']) ?>">
</label>
                    <label>Maximum budget (BDT)<input type="number" name="budget_max" min="0.01" max="99999999.99" step="0.01" required value="<?= mmEscape($fields['budget_max']) ?>">
</label>
                    <label>Preferred service date<input type="date" name="preferred_date" min="<?= $today ?>" max="9999-12-31" required value="<?= mmEscape($fields['preferred_date']) ?>">
</label>
                    <fieldset class="bidding-wide"><legend>Preferred service time (optional, Bangladesh time)</legend>
                        <p>Enter both times for a same-day window, or leave both blank. Providers' declared schedules can then be compared with this window.</p>
                        <div class="bidding-time-fields">
                            <label for="service-start-time">Start time<input id="service-start-time" type="time" name="service_start_time" value="{{ is_scalar($fields['service_start_time']) ? $fields['service_start_time'] : '' }}"></label>
                            <label for="service-end-time">End time<input id="service-end-time" type="time" name="service_end_time" value="{{ is_scalar($fields['service_end_time']) ? $fields['service_end_time'] : '' }}"></label>
                        </div>
                    </fieldset>
                    <label>Bidding deadline<input type="datetime-local" name="bidding_deadline" min="<?= now()->modify('+1 minute')->format('Y-m-d\TH:i') ?>" max="9999-12-31T23:59" required value="<?= mmEscape($fields['bidding_deadline']) ?>">
</label>
                    <div class="bidding-actions bidding-wide">
<button type="submit" class="button button-primary"><?= $editId ? 'Save changes' : 'Create post' ?>
</button><?php if ($editId): ?>
<a href="{{ route('bidding-posts.index') }}" class="button button-outline">Cancel editing</a><?php endif; ?>
</div>
                </form>
            </section>
            <section class="bidding-section" aria-labelledby="saved-posts-title">
                <h2 id="saved-posts-title">Your posts (<?= $total ?>)</h2>
                <?php if (!$posts): ?>
<div class="detail-card">
<p>You have no bidding posts yet. Create your first request above.</p>
</div><?php endif; ?>
                <?php foreach ($posts as $post): ?>
                    <?php $expired = $post['bidding_deadline'] <= now()->format('Y-m-d H:i:s'); $status = $post['selection'] ? 'selected' : ($post['status'] === 'open' && $expired ? 'expired' : $post['status']); ?>
                    <article class="detail-card bidding-section">
                        <div class="bidding-post-heading">
<h3>#<?= (int) $post['id'] ?> &middot; <?= mmEscape($post['title']) ?>
</h3>
<span class="status-badge <?= $status === 'open' ? 'status-pending' : 'status-cancelled' ?>"><?= mmEscape(ucfirst($status)) ?>
</span>
</div>
                        <p class="bidding-description"><?= nl2br(mmEscape($post['description'])) ?>
</p>
                        <dl class="bidding-meta">
                            <div>
<dt>Created at (Bangladesh)</dt>
<dd><?= mmEscape($post['created_at']) ?>
</dd>
</div>
                            <div>
<dt>Updated at (Bangladesh)</dt>
<dd><?= mmEscape($post['updated_at']) ?>
</dd>
</div>
                            <div>
<dt>Category</dt>
<dd><?= mmEscape($categories[$post['category']] ?? $post['category']) ?>
</dd>
</div>
                            <div>
<dt>Location</dt>
<dd><?= mmEscape($post['location']) ?>
</dd>
</div>
                            <div>
<dt>Budget</dt>
<dd>BDT <?= number_format((float) $post['budget_min'], 2) ?> &ndash; <?= number_format((float) $post['budget_max'], 2) ?>
</dd>
</div>
                            <div>
<dt>Service date</dt>
<dd><?= mmEscape($post['preferred_date']) ?>
</dd>
</div>
                            <?php if ($post['service_start_time'] && $post['service_end_time']): ?>
                            <div><dt>Service time (Bangladesh)</dt><dd><?= mmEscape(substr($post['service_start_time'], 0, 5)) ?>–<?= mmEscape(substr($post['service_end_time'], 0, 5)) ?></dd></div>
                            <?php endif; ?>
                            <div>
<dt>Deadline (Bangladesh)</dt>
<dd><?= mmEscape($post['bidding_deadline']) ?>
</dd>
</div>
                            <div>
<dt>Offers recorded</dt>
<dd><?= (int) $post['bid_count'] ?>
</dd>
</div>
                        </dl>
                        <a class="button button-outline button-small" href="{{ route('bidding-posts.show', $post['id']) }}">View received proposals</a>
                        @if($post['selection'])@include('features.provider-commission.assignment-status',['assignment'=>$post['selection']])<p>Selected provider: {{ $post['selection']->provider->name }} <a href="{{ route('customer.bids.selection', $post['id']) }}">View accepted selection</a></p>@endif
                        <?php if ($post['status'] === 'open' && !$post['selection']): ?>
                            <div class="bidding-actions">
                                <?php if (!$expired && (int) $post['bid_count'] === 0): ?>
<a class="button button-outline button-small" href="?edit=<?= (int) $post['id'] ?>#post-form">Edit post</a><?php endif; ?>
                                <?php foreach (['closed' => 'Close bidding', 'cancelled' => 'Cancel request'] as $value => $label): ?>
                                <form method="post" action="{{ route('bidding-posts.store') }}" data-confirm="{{ $label }} for post #{{ $post['id'] }}? The request history will be kept.">
@csrf

                                    <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                                    <input type="hidden" name="action" value="<?= $value ?>">
                                    <button type="submit" class="button button-outline button-small"><?= $label ?>
</button>
                                </form>
                                <?php endforeach; ?>
                            </div>
                        <?php elseif (!$expired && (int) $post['bid_count'] === 0 && in_array($post['status'], ['closed', 'cancelled'], true)): ?>
                            <form method="post" action="{{ route('bidding-posts.store') }}" class="bidding-actions">
                                @csrf
                                <input type="hidden" name="post_id" value="{{ $post['id'] }}">
                                <input type="hidden" name="action" value="reopen">
                                <button type="submit" class="button button-outline button-small">Reopen post</button>
                            </form>
                        <?php endif; ?>
                    </article>
                <?php endforeach; ?>
                <?php if ($pages > 1): ?>
<nav class="bidding-actions" aria-label="Post pages"><?php if ($page > 1): ?>
<a class="button button-outline button-small" href="?page=<?= $page - 1 ?>">Previous</a><?php endif; ?>
<span>Page <?= $page ?> of <?= $pages ?>
</span><?php if ($page < $pages): ?>
<a class="button button-outline button-small" href="?page=<?= $page + 1 ?>">Next</a><?php endif; ?>
</nav><?php endif; ?>
                <p>Posts can be edited until the deadline if no offers have been recorded. Closed or cancelled posts can be reopened before the deadline if they have no offers. Closing or cancelling does not create a booking.</p>
            </section>
        </div>
    </main>
</div>
</body>
</html>
