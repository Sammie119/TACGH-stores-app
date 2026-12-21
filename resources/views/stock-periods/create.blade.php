{{-- resources/views/stock-periods/create.blade.php --}}
@extends('layouts.app')
@section('title', 'New Stock Period')
@section('header', 'New Stock Period')
@section('subheader', 'Create a new stock counting period')

@section('content')
    <form id="main-form" method="POST"
          action="{{ route('stock-periods.store') }}">
        @csrf
        @include('stock-periods._form', ['stockPeriod' => null])
    </form>
@endsection
