<p>Hello {{ $invoice->buyer['contact'] ?? '' }},</p>
<p>{{ $text }}</p>
<p>Invoice <strong>{{ $invoice->number }}</strong> · to pay <strong>{{ app(\App\Platform\Services\PlatformRules::class)->money($invoice->total - $invoice->paid, 2, $invoice->seller['currency'] ?? null) }}</strong> · due {{ $invoice->due_on->format('d M Y') }}</p>
@if($invoice->seller['bank_account'] ?? '')
<p>Pay by transfer: {{ $invoice->seller['bank_name'] }}, account {{ $invoice->seller['bank_account'] }}, branch {{ $invoice->seller['bank_branch'] }}.<br>
Reference: <strong>{{ $invoice->buyer['reference'] }}</strong> (please use exactly this, so your payment is recognised).</p>
@endif
<p>{{ $invoice->seller['company_name'] }}<br>{{ $invoice->seller['company_phone'] }} {{ $invoice->seller['company_email'] }}</p>
