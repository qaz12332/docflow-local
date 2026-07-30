<div class="doc-header">
    <div class="doc-logo">
        @if($company && $company->logo_path)
            <img src="{{ asset('storage/'.$company->logo_path) }}" alt="LOGO">
        @endif
    </div>
    <div class="doc-company">
        <div class="doc-company-name">{{ $company->company_name ?? '' }}</div>
        <div class="doc-company-en">{{ ($company->brand_name ? 'U-PLATING · '.$company->brand_name.' Surface Technology' : '') }}</div>
        <div class="doc-contact">
            <span>地址：{{ $company->address ?? '' }}</span>
            <span>电话：{{ $company->phone ?? '' }}</span>
            <span>税号：{{ $company->tax_number ?? '' }}</span>
            <span>开户行：{{ $company->bank_name ?? '' }}</span>
            <span>账号：{{ $company->bank_account ?? '' }}</span>
        </div>
    </div>
</div>
