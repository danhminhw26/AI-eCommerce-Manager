@extends('layouts.app')
@section('title', 'Kho hàng')
@section('content')
<div id="view"><div class="skel"></div></div>
@endsection
@push('scripts')
<script src="{{ asset('assets/js/pages/inventory.js') }}"></script>
@endpush
