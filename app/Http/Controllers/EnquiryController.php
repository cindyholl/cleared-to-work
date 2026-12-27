<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEnquiryRequest;
use App\Mail\EnquiryReceived;
use App\Models\Enquiry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Mail;

class EnquiryController extends Controller
{
    public function store(StoreEnquiryRequest $request): RedirectResponse
    {
        if (filled($request->input('website'))) {
            return back()->with('enquirySent', true);
        }

        $enquiry = Enquiry::query()->create($request->safe()->only([
            'name',
            'company',
            'email',
            'message',
            'source',
        ]));

        Mail::to(config('mail.enquiry_to'))->send(new EnquiryReceived($enquiry));

        return back()->with('enquirySent', true);
    }
}
