@extends('layouts.mobile')

@section('title', '产品 · ' . \App\Support\CompanyBrand::appName())
@section('header', '产品')

@section('content')
    {{-- v4.0.0 手机查产品：复用现有 Products 组件（业务逻辑/视图零改），仅换手机布局 --}}
    <div class="mobile-page">
        <livewire:products />
    </div>
@endsection
