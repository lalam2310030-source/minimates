<section class="provider-panel">
    <h2>Professional verification</h2>
    <p>{{ auth()->user()->approvedVerification ? 'Verified professional information' : (auth()->user()->latestVerification ? ucfirst(auth()->user()->latestVerification->status).' verification request' : 'Not verified') }}</p>
    <a class="button button-outline" href="{{ route('provider.verification.index') }}">View verification and request review</a>
</section>
