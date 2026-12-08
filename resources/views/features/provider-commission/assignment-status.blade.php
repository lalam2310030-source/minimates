@if($assignment->status==='completed' && $assignment->completed_at)
@php($commissionRecord=$assignment->commissionObligation)
<div class="commission-status"><h3>Work &amp; financial settlement</h3><p>Work status: Completed &middot; Customer confirmation {{ $assignment->completed_at->format('d M Y, H:i') }}</p>
@if($commissionRecord)<p><strong>{{ $commissionRecord->financial_label }}</strong></p><p>Commission: {{ str_replace('_',' ',$commissionRecord->status) }} &middot; {{ $commissionRecord->processing_mode }}</p>
@if($commissionRecord->financial_status==='financially_closed')<p class="commission-finished">100% Finished &middot; Simulation Only</p>
@elseif($commissionRecord->outstandingCents()>0)<p>Service work completed. Provider commission settlement pending. This is the provider's responsibility.</p>@endif
@if($commissionRecord->hold_reason)<p>{{ $commissionRecord->hold_reason }}</p>@endif
@if(auth()->user()->account_type==='provider')<a class="button button-primary" href="{{ route($commissionRecord->outstandingCents()>0?'provider.commissions.checkout':'provider.commissions.receipt',$commissionRecord->id) }}">{{ $commissionRecord->outstandingCents()>0?'Pay Commission':'View Commission Receipt' }}</a>@endif
@else<p>Work is confirmed complete. Financial assessment has not yet been recorded; this is not a financially closed assignment.</p>@endif</div>
@endif
