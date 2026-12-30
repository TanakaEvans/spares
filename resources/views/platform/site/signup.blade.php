@extends('platform.site.layout')
@section('title', 'Try it free')
@section('content')
<h1>Start your shop</h1>
@if(session('done'))<p class="done" role="status">{{ session('done') }}</p>
@elseif(! $open)<p>New shops cannot sign up by themselves yet. Please contact us{{ $details['company_phone'].$details['company_email'] ? ': '.trim($details['company_phone'].' '.$details['company_email']) : '' }}.</p>
@else
<p>Free for {{ $trial }} days. No card needed.</p>
<form method="POST" action="{{ route('platform.signup') }}">@csrf
    <input type="hidden" name="stamp" value="{{ $stamp }}"><div class="trap" aria-hidden="true"><input name="website" tabindex="-1" autocomplete="off"></div>
    <label for="business_name">Name of your business</label><input id="business_name" name="business_name" required maxlength="150" value="{{ old('business_name') }}">@error('business_name')<p class="error">{{ $message }}</p>@enderror
    <label for="slug">Your web address</label><input id="slug" name="slug" required maxlength="40" value="{{ old('slug') }}" aria-describedby="slug-help"><span class="small" id="slug-help">You will open <strong>your-name.{{ $base }}</strong></span>@error('slug')<p class="error">{{ $message }}</p>@enderror
    <label for="type">What do you do?</label><select id="type" name="type">@foreach(['spares' => 'We sell spares', 'both' => 'We sell spares and repair cars', 'workshop' => 'We repair cars'] as $k => $l)<option value="{{ $k }}" @selected(old('type') === $k)>{{ $l }}</option>@endforeach</select>
    <label for="owner_name">Your name</label><input id="owner_name" name="owner_name" required autocomplete="name" value="{{ old('owner_name') }}">
    <label for="email">Your email</label><input id="email" name="email" type="email" required autocomplete="email" value="{{ old('email') }}">@error('email')<p class="error">{{ $message }}</p>@enderror
    <label for="phone">Your phone</label><input id="phone" name="phone" type="tel" autocomplete="tel" value="{{ old('phone') }}">
    <label for="country">Country</label><select id="country" name="country" required>@foreach($countries as $code => $name)<option value="{{ $code }}" @selected(old('country') === $code)>{{ $name }}</option>@endforeach</select>@error('country')<p class="error">{{ $message }}</p>@enderror
    <label for="city">Town</label><input id="city" name="city" value="{{ old('city') }}">
    <label for="plan_id">Plan</label><select id="plan_id" name="plan_id">@foreach($plans as $p)<option value="{{ $p->id }}" @selected(old('plan_id') == $p->id)>{{ $p->name }}: {{ app(\App\Platform\Services\PlatformRules::class)->money((float) $p->current()->price_month, 0) }} a month after the trial</option>@endforeach</select>
    <label style="font-weight:400"><input type="checkbox" name="terms" value="1"> I have read the <a href="{{ route('platform.terms') }}">terms</a> and the <a href="{{ route('platform.privacy') }}">privacy notice</a>, and I agree.</label>@error('terms')<p class="error">{{ $message }}</p>@enderror
    <p><button class="button">Start</button></p>
</form>
@endif
@endsection
