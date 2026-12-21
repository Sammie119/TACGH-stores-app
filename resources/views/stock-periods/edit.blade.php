{{-- resources/views/stock-periods/edit.blade.php --}}
@extends('layouts.app')
@section('title', 'Edit Stock Period')
@section('header', 'Edit Stock Period')
@section('subheader', $stockPeriod->name)

@section('content')
    <form id="main-form" method="POST"
          action="{{ route('stock-periods.update', $stockPeriod) }}">
        @csrf @method('PUT')
        @include('stock-periods._form', ['stockPeriod' => $stockPeriod])
    </form>
@endsection
