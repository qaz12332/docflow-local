@extends('layouts.mobile')

@section('title', '记账 · ' . \App\Support\CompanyBrand::appName())
@section('header', '记账')

@section('content')
    {{-- v4.0.0 手机记账：复用现有 Ledger 组件（业务逻辑/视图零改），仅换手机布局 --}}
    <div class="mobile-page">
        <livewire:ledger />
    </div>
@endsection
