<?php

namespace App\Features\Provider;

use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BidHistoryController
{
    public function __invoke(Request $request): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['submitted', 'withdrawn'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:100000'],
        ]);
        $bids = $request->user()->bids()->with('post.customer:id,account_type,account_status', 'post.selection')
            ->when($request->filled('status'), fn ($query) => $query->where('status', $filters['status']))
            ->latest('created_at')->latest('id')->paginate(12)->withQueryString();

        return view('features.provider.bids', compact('bids', 'filters') + [
            'activePage' => 'bids', 'pageLabel' => 'My bids',
        ]);
    }
}
