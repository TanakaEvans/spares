@extends('platform.site.layout')
@section('title', 'Find my shop')
@section('content')
<h1>Find my shop</h1>
@if(session('done'))<p class="done" role="status">{{ session('done') }}</p>@endif
<p>Every shop has its own web address. Type the owner’s email and we will send it.</p>
<form method="POST" action="{{ route('platform.find') }}">@csrf
    <label for="email">Email</label><input id="email" name="email" type="email" required autocomplete="email">@error('email')<p class="error">{{ $message }}</p>@enderror
    <p><button class="button">Send it to me</button></p>
</form>
@endsection
