@extends('layouts.app')
@section('title', 'Báo cáo ngày')
@section('content')
<div class="card"><div class="bar" id="filters"></div><div id="view"><div class="skel"></div></div></div>
@endsection
@push('scripts')
<script src="{{ asset('assets/js/pages/daily.js') }}"></script>
@endpush
