@extends('layouts.app')
@section('title', 'Kết nối sàn')
@section('content')
@if (session('integration_error'))<div class="al" role="alert"><b>Kết nối chưa thành công</b><br>{{ session('integration_error') }}</div>@endif
@if (session('integration_status'))<div class="al ok" role="status"><b>Đã kết nối thành công.</b></div>@endif
<div id="view"><div class="skel"></div></div>
@endsection
@push('scripts')
<script src="{{ asset('assets/js/pages/integrations.js') }}"></script>
@endpush
