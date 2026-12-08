@extends('layouts.app')
@section('title', 'Người dùng')
@section('content')
<div id="view"><div class="skel"></div></div>
@endsection
@push('scripts')
<script src="{{ asset('assets/js/pages/users.js') }}"></script>
@endpush
