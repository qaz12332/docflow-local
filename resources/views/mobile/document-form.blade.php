@extends('layouts.mobile')

@section('title', '开单 · ' . \App\Support\CompanyBrand::appName())
@section('header', '新建单据')

@section('content')
    {{-- v4.0.0 手机开单表单：复用现有 DocumentForm 组件（业务逻辑/视图零改），仅换手机布局 --}}
    <div class="mobile-page mobile-document-form">
        <livewire:document-form :type="$type ?? null" :id="$id ?? null" :mobile="true" />
    </div>
@endsection
