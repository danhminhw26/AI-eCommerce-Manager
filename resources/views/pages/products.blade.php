@extends('layouts.app')
@section('title', 'Sản phẩm')
@section('content')
<div class="tabs" id="tabs"><button data-t="list" class="on">Danh sách</button><button data-t="perf">Hiệu quả bán hàng</button></div><div id="view"><div class="skel"></div></div>
@endsection
@push('scripts')
<script src="{{ asset('assets/js/pages/products.js') }}"></script>
@endpush
