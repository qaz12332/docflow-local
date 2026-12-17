@extends('layouts.mobile')

@section('title', '客户 · ' . \App\Support\CompanyBrand::appName())
@section('header', '客户')

@section('content')
    {{-- v4.0.0 手机查客户：复用现有 Customers 组件（业务逻辑/视图零改），仅换手机布局 --}}
    <div class="mobile-page">
        <livewire:customers />
    </div>
@endsection
