@extends('platform.site.layout')
@section('title', 'Spares shop and workshop software')
@section('content')
<h1>Run your spares shop and workshop from one place</h1>
<p style="max-width:42rem">Sell at the counter, know what is on every shelf, see who owes you, order before you run out, and keep job cards for the workshop. The books are kept for you as you work.</p>
@if($open)<p><a class="button" href="{{ route('platform.signup') }}">Try it free for {{ $trial }} days</a></p><p class="small">No card needed. Your information stays yours: you can download everything at any time.</p>
@else<p class="small">New shops cannot sign up by themselves yet. Please contact us.</p>@endif
<h2 id="prices">Prices</h2>
@if($open)
<div class="plans">
@foreach($plans as $plan)@php($v = $plan->current())
    <div class="plan"><h3 style="margin:0">{{ $plan->name }}</h3><p>{{ $plan->description }}</p><p><span class="price">{{ app(\App\Platform\Services\PlatformRules::class)->money((float) $v->price_month, 0) }}</span> a month<br><span class="small">or {{ app(\App\Platform\Services\PlatformRules::class)->money((float) $v->price_year, 0) }} a year</span></p>
    <p class="small">{{ $v->included_branches }} {{ $v->included_branches === 1 ? 'branch' : 'branches' }}, {{ $v->included_users }} people @if($v->price_branch > 0)<br>Extra branch {{ app(\App\Platform\Services\PlatformRules::class)->money((float) $v->price_branch, 0) }} a month @endif</p></div>
@endforeach
</div>
@else<p>Please contact us for prices.</p>@endif
@endsection
