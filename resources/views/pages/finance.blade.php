@extends('layouts.app')
@section('title', 'Tài chính')
@section('content')
<div id="view"><div class="skel"></div></div>
@endsection
@push('scripts')
<script src="{{ asset('assets/js/pages/finance.js') }}"></script>
@endpush
