@extends('layouts.app')
@section('title', 'Tổng quan')
@section('content')
<div id="view"><div class="skel"></div></div>
@endsection
@push('scripts')
<script src="{{ asset('assets/js/pages/dashboard.js') }}"></script>
@endpush
