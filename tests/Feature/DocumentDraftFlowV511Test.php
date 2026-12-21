<?php

namespace Tests\Feature;

use App\Livewire\DocumentForm;
use App\Livewire\Documents;
use App\Models\Customer;
use App\Models\Document;
use App\Support\DocumentDraft;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * v5.11.0：新建单据直达「流程页」。
 *
 * 点任何「新建 XX」入口 → 直接生成一张空白草稿并 302 到带流程条的编辑页；
 * 旧的空白新建页下线；停用 / 未知类型仍 404。
 */
class DocumentDraftFlowV511Test extends TestCase
{
    use RefreshDatabase;

    public function test_新建入口直接生成空白草稿并302到编辑页_全部启用类型(): void
    {
        $types = array_keys(array_filter(
            config('document_types.types', []),
            static fn (array $t): bool => (bool) ($t['enabled'] ?? false)
        ));
        $this->assertNotEmpty($types);

        foreach ($types as $type) {
            $before = Document::where('type', $type)->count();
            $resp = $this->get(route('documents.create', $type));

            $doc = Document::where('type', $type)->latest('id')->first();
            $this->assertNotNull($doc, "类型 {$type} 新建入口应生成一张空白草稿");
            $this->assertSame($before + 1, Document::where('type', $type)->count(), "类型 {$type} 应只新增一张草稿");
            $resp->assertRedirect(route('documents.edit', $doc->id));

            $meta = config("document_types.types.{$type}");
            $this->assertMatchesRegularExpression('/^' . $meta['prefix'] . '-\d{4}-\d{4}$/', (string) $doc->doc_no);
            $this->assertSame($meta['label'] . ' ' . $doc->doc_no, $doc->title);
            $this->assertEquals(now()->format('Y-m-d'), $doc->issued_date?->format('Y-m-d'));
            $this->assertNull($doc->customer_id);
            $this->assertNull($doc->order_id);
            $this->assertNull($doc->quotation_id);
            $this->assertNotEmpty($doc->data);

            // 编辑页 200；销售流程类型带流程步骤条，采购不渲染步骤条
            $editHtml = (string) $this->get(route('documents.edit', $doc->id))->assertOk()->getContent();
            if ($type === 'purchase') {
                $this->assertStringNotContainsString('aria-label="业务流程步骤"', $editHtml);
            } else {
                $this->assertStringContainsString('aria-label="业务流程步骤"', $editHtml);
            }
        }
    }

    public function test_草稿默认数据与表单新建默认一致(): void
    {
        $q = DocumentDraft::create('quotation');
        $this->assertSame('prepay_50', $q->data['payment']);
        $this->assertSame('¥', $q->data['currency']);
        $this->assertCount(1, $q->data['items']);
        $this->assertArrayHasKey('customer_name', $q->data);

        $ct = DocumentDraft::create('contract');
        $this->assertSame(DocumentForm::DEFAULT_LEGAL_CLAUSES, $ct->data['legal_clauses']);
        $this->assertSame('prepay_50', $ct->data['payment']);
        $this->assertCount(1, $ct->data['items']);

        $st = DocumentDraft::create('statement');
        $this->assertSame(now()->startOfMonth()->format('Y-m-d'), $st->data['period_start']);
        $this->assertSame(now()->endOfMonth()->format('Y-m-d'), $st->data['period_end']);
        $this->assertSame('0.00', $st->data['opening']);
        $this->assertSame('0.00', $st->data['payment_made']);

        $d = DocumentDraft::create('delivery');
        $this->assertStringContainsString('验收', $d->data['remark']);
        $this->assertCount(1, $d->data['items']);

        $p = DocumentDraft::create('purchase');
        $this->assertNotEmpty($p->data['remark']);
        $this->assertSame(DocumentDraft::defaultDisclaimer(), $p->data['remark']);
        $this->assertCount(1, $p->data['items']);
    }

    public function test_带customer参数新建各类型草稿按类型预填客户字段(): void
    {
        $customer = Customer::create([
            'name' => '预填客户', 'code' => 'PC-1',
            'address' => '注册地址', 'shipping_address' => '收货地址',
            'contact_name' => '联系人甲', 'phone' => '13800000000',
        ]);

        $q = DocumentDraft::create('quotation', $customer->id);
        $this->assertSame($customer->id, (int) $q->customer_id);
        $this->assertSame('预填客户', $q->data['customer_name']);
        $this->assertSame('注册地址', $q->data['customer_address']);
        $this->assertSame('联系人甲', $q->data['contact']);
        $this->assertSame('13800000000', $q->data['phone']);

        $d = DocumentDraft::create('delivery', $customer->id);
        $this->assertSame('预填客户', $d->data['customer_name']);
        $this->assertSame('收货地址', $d->data['customer_address'], 'delivery 地址优先 shipping_address');

        $s = DocumentDraft::create('statement', $customer->id);
        $this->assertSame('预填客户', $s->data['customer_name']);
        $this->assertSame('收货地址', $s->data['customer_address']);
        $this->assertSame('联系人甲', $s->data['customer_contact']);
        $this->assertSame('13800000000', $s->data['customer_phone']);

        $ct = DocumentDraft::create('contract', $customer->id);
        $this->assertSame('预填客户', $ct->data['party_a_name']);
        $this->assertSame('注册地址', $ct->data['party_a_address']);
        $this->assertSame('联系人甲', $ct->data['party_a_rep']);

        $p = DocumentDraft::create('purchase', $customer->id);
        $this->assertSame('预填客户', $p->data['supplier_name']);
        $this->assertSame('联系人甲', $p->data['supplier_contact']);
        $this->assertSame('13800000000', $p->data['supplier_phone']);
        $this->assertSame('注册地址', $p->data['supplier_address']);
    }

    public function test_不存在的customerId被忽略不崩溃(): void
    {
        $resp = $this->get(route('documents.create', ['type' => 'quotation', 'customer' => 999999]));

        $doc = Document::where('type', 'quotation')->latest('id')->firstOrFail();
        $resp->assertRedirect(route('documents.edit', $doc->id));
        $this->assertNull($doc->customer_id);
        $this->assertSame('', $doc->data['customer_name']);
    }

    public function test_手机端新建入口生成草稿并跳手机编辑页且停用类型仍404(): void
    {
        $resp = $this->get(route('mobile.documents.create', 'delivery'));

        $doc = Document::where('type', 'delivery')->latest('id')->firstOrFail();
        $resp->assertRedirect(route('mobile.documents.edit', $doc->id));

        $this->get('/m/documents/create/unknown')->assertNotFound();
        $this->get('/documents/create/manual')->assertNotFound();
        $this->get('/m/documents/create/manual')->assertNotFound();
    }

    public function test_草稿在单据列表可见并可删除(): void
    {
        $this->get(route('documents.create', 'quotation'));
        $doc = Document::where('type', 'quotation')->latest('id')->firstOrFail();

        Livewire::test(Documents::class)->assertSee($doc->doc_no);

        Livewire::test(Documents::class)->call('delete', $doc->id);
        $this->assertDatabaseMissing('documents', ['id' => $doc->id]);
    }

    public function test_草稿编辑页保存不新建第二张单据(): void
    {
        $this->get(route('documents.create', 'quotation'));
        $doc = Document::where('type', 'quotation')->latest('id')->firstOrFail();
        $count = Document::count();

        Livewire::test(DocumentForm::class, ['id' => $doc->id])
            ->set('data.customer_name', '草稿客户')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('documents.edit', $doc->id));

        $this->assertSame($count, Document::count(), '保存草稿不应新建第二张单据');
        $this->assertSame('草稿客户', $doc->fresh()->data['customer_name']);
        $this->assertSame($doc->doc_no, $doc->fresh()->doc_no, '保存后单号不变');
    }

    public function test_连续新建同类草稿单号递增不复用(): void
    {
        $first = DocumentDraft::create('quotation');
        $second = DocumentDraft::create('quotation');

        $this->assertStringEndsWith('-0001', $first->doc_no);
        $this->assertStringEndsWith('-0002', $second->doc_no);
    }
}
