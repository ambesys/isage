@extends('platform::pages._layout')
@if ($facts !== [])
@section('facts')
@foreach ($facts as $fact)<li>{!! $fact !!}</li>
@endforeach
@endsection
@endif
@section('body')
{!! $html !!}
@endsection
