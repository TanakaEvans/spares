@extends('platform.site.layout')
@section('title', $title)
@section('content')<h1>{{ $title }}</h1><div style="max-width:44rem">{!! $text !== '' ? nl2br(e($text)) : 'This text is not ready yet. Please contact us.' !!}</div>@endsection
