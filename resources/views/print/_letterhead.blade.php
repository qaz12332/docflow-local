@php
$__p = ($doc->data['print'] ?? []);
$__hstyle = $__p['header_style'] ?? 'standard';
$__fields = $__p['header_fields'] ?? ['address', 'phone', 'tax', 'bank', 'account'];
$__showAddress = in_array('address', $__fields);
$__showPhone   = in_array('phone', $__fields);
$__showTax     = in_array('tax', $__fields);
$__showBank    = in_array('bank', $__fields);
$__showAccount = in_array('account', $__fields);
$__note = trim((string) ($__p['header_note'] ?? ''));
// Logo 优先读 brand_assets 默认项；未上传时兼容旧 company_settings.logo_path。
$__logoAsset = \App\Models\BrandAsset::ofKind('logo')->isDefault()->orderBy('sort_order')->orderBy('id')->first();
$__logoPath = $__logoAsset?->file_path ?: ($company?->logo_path ?? null);
@endphp
@if($__hstyle !== 'none')
<div class="doc-header">
    <div class="doc-logo">
        @if($__logoPath)
            <img src="{{ asset('storage/'.$__logoPath) }}" alt="LOGO">
        @endif
    </div>
    <div class="doc-company">
        <div class="doc-company-name">{{ $company->company_name ?? '' }}</div>
        <div class="doc-company-en">{{ ($company?->brand_name ? 'U-PLATING · '.$company->brand_name.' Surface Technology' : '') }}</div>
        <div class="doc-contact">
            @if($__showAddress)<span>地址：{{ $company->address ?? '' }}</span>@endif
            @if($__showPhone)<span>电话：{{ $company->phone ?? '' }}</span>@endif
            @if($__showTax)<span>税号：{{ $company->tax_number ?? '' }}</span>@endif
            @if($__showBank)<span>开户行：{{ $company->bank_name ?? '' }}</span>@endif
            @if($__showAccount)<span>账号：{{ $company->bank_account ?? '' }}</span>@endif
        </div>
    </div>
</div>
@if($__note)<div class="doc-header-note">{{ $__note }}</div>@endif
@endif
