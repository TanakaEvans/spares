@extends('platform.site.layout')
@section('title', 'Start your shop')
@section('content')
@error('slug')<p class="error" role="alert">{{ $message }}</p>@enderror
@if($signup)
<h1>{{ $signup->business_name }} is almost ready</h1><p>Press the button once. It takes a few seconds. Then you choose your password.</p>
<form method="POST" onsubmit="this.querySelector('button').disabled=true;this.querySelector('button').textContent='Making your shop…'">@csrf<button class="button">Make my shop</button></form>
@else<h1>This link no longer works</h1><p>It was used already or is older than a day. <a href="{{ route('platform.find') }}">Find my shop</a> or <a href="{{ route('platform.signup') }}">sign up again</a>.</p>@endif
@endsection
