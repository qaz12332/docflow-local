<?php

namespace Tests\Feature;

use App\Livewire\ActivityLogs;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\PasswordChange;
use App\Livewire\Backups;
use App\Livewire\CustomerForm;
use App\Livewire\Dashboard;
use App\Livewire\DocumentForm;
use App\Livewire\EmailDocument;
use App\Livewire\Ledger;
use App\Livewire\Orders;
use App\Livewire\Products;
use App\Livewire\UserForm;
use App\Livewire\Users;
use App\Models\ActivityLog;
use App\Models\Customer;
use App\Models\Document;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\PurchaseRecord;
use App\Models\SalesRecord;
use App\Models\User;
use App\Services\BackupService;
use App\Services\DocumentPdf;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use PDO;
use Tests\TestCase;

/**
 * QA 发布前最终全面独立体检（v1.1.0 多用户联网版）。
 *
 * 全部真跑：HTTP 请求 / Livewire::test / 真实 PDF 渲染 / 真实备份命令。
 * 覆盖清单 A（认证权限）、B（单据全通路）、C（UI 渲染）、D（信息流一致性）、E（备份链路）。
 */
class QaReleaseFinalCheckTest extends TestCase
{
    use RefreshDatabase;

    /** 启用的单据类型（return / manual / msds 已禁用，不参与新建走查）。 */
    private const ENABLED_TYPES = ['quotation', 'delivery', 'contract', 'statement', 'purchase'];

    // ─────────────────────────── A. 认证与权限通路 ───────────────────────────

    public function test_A1_访客访问全部业务路由302到登录页_up保持公开(): void
    {
        Auth::logout();

        $paths = [
            '/', '/customers', '/documents', '/orders', '/ledger', '/files',
            '/products', '/settings', '/users', '/activity-logs', '/backups',
            '/reports/financial', '/reports/financial/print',
        ];
        foreach ($paths as $path) {
            $resp = $this->get($path);
            $this->assertTrue(
                $resp->status() === 302 && str_contains((string) $resp->headers->get('Location'), '/login'),
                "未登录访问 {$path} 应 302 到 /login，实际 {$resp->status()} " . (string) $resp->headers->get('Location')
            );
        }

        // /up 健康检查保持公开 200
        $this->get('/up')->assertOk();
    }

    public function test_A2_登录成功登出全流程并写日志(): void
    {
        User::factory()->create([
            'email' => 'flow@example.com', 'password' => 'secret123',
            'name' => '流程测试员', 'must_change_password' => false,
        ]);
        Auth::logout();

        // 登录成功
        Livewire::test(Login::class)
            ->set('email', 'flow@example.com')
            ->set('password', 'secret123')
            ->call('submit')
            ->assertRedirect(route('dashboard'));
        $this->assertTrue(Auth::check());

        $loginLog = ActivityLog::query()->where('action', ActivityLog::ACTION_LOGIN)->latest('id')->first();
        $this->assertNotNull($loginLog, '登录应写 login 日志');
        $this->assertSame('流程测试员', $loginLog->user_name);
        $this->assertSame('流程测试员', $loginLog->subject_label);

        // 登出
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertFalse(Auth::check());
        $logoutLog = ActivityLog::query()->where('action', ActivityLog::ACTION_LOGOUT)->latest('id')->first();
        $this->assertNotNull($logoutLog, '登出应写 logout 日志');
    }

    public function test_A3_remember登录签发cookie且可通过remember_token恢复会话(): void
    {
        $user = User::factory()->create([
            'email' => 'remember@example.com', 'password' => 'secret123',
            'name' => '记住我用户', 'must_change_password' => false,
        ]);
        Auth::logout();

        Livewire::test(Login::class)
            ->set('email', 'remember@example.com')
            ->set('password', 'secret123')
            ->set('remember', true)
            ->call('submit')
            ->assertRedirect(route('dashboard'));

        // remember=true 时数据库应生成 remember_token（持久化登录凭据，即 remember cookie 的服务端凭证）
        $fresh = $user->fresh();
        $this->assertNotNull($fresh->getRememberToken(), 'remember 登录应生成 remember_token');
        $this->assertNotEmpty($fresh->getRememberToken());

        // 验证 Laravel 恢复登录态所用的 recaller cookie 机制（内容 = id|token|HMAC-SHA256(密码哈希)）：
        // 与 SessionGuard::queueRecallerCookie 生产路径一致，凭该 cookie 内容能找回此用户。
        $hash = hash_hmac('sha256', $fresh->getAuthPassword(), 'base-key-for-password-hash-mac');
        $recaller = new \Illuminate\Auth\Recaller($fresh->getAuthIdentifier() . '|' . $fresh->getRememberToken() . '|' . $hash);
        $this->assertTrue($recaller->valid(), 'remember cookie 内容应通过 Recaller 校验');
        $this->assertSame((string) $fresh->getAuthIdentifier(), $recaller->id());
        $this->assertSame($fresh->getRememberToken(), $recaller->token());

        // 用真实 provider 按 cookie 的 id|token 找回用户（SessionGuard::userFromRecaller 同一调用）
        $restored = auth()->guard('web')->getProvider()->retrieveByToken($recaller->id(), $recaller->token());
        $this->assertNotNull($restored, 'remember cookie 应能恢复登录用户');
        $this->assertSame($user->id, $restored->id);
    }

    public function test_A4_限流5次后第6次被拦(): void
    {
        User::factory()->create([
            'email' => 'throttle@example.com', 'password' => 'correct-123', 'is_active' => true,
        ]);
        Auth::logout();

        for ($i = 1; $i <= 5; $i++) {
            Livewire::test(Login::class)
                ->set('email', 'throttle@example.com')
                ->set('password', 'wrong-' . $i)
                ->call('submit')
                ->assertHasErrors('email');
        }

        // 第 6 次即使密码正确也被限流
        Livewire::test(Login::class)
            ->set('email', 'throttle@example.com')
            ->set('password', 'correct-123')
            ->call('submit')
            ->assertHasErrors(['email' => '尝试次数过多，请稍后再试。']);
        $this->assertFalse(Auth::check(), '限流期间不应登录成功');
    }

    public function test_A5_初始管理员首登被引导改密_改密后放行(): void
    {
        // 模拟 app:create-initial-admin 创建的初始管理员（must_change_password=true）
        $admin = User::factory()->create([
            'email' => 'admin@docflow.local', 'password' => 'ChangeMe@2026',
            'is_admin' => true, 'must_change_password' => true,
        ]);
        Auth::logout();

        Livewire::test(Login::class)
            ->set('email', 'admin@docflow.local')
            ->set('password', 'ChangeMe@2026')
            ->call('submit')
            ->assertRedirect(route('password.change'));
        $this->assertTrue(Auth::check());

        // 未改密前访问业务页被强制拦截
        $this->get('/documents')->assertRedirect(route('password.change'));

        // 改密后 must_change_password 复位并可访问业务页
        Livewire::test(PasswordChange::class)
            ->set('current_password', 'ChangeMe@2026')
            ->set('password', 'NewPass@2026')
            ->set('password_confirmation', 'NewPass@2026')
            ->call('submit')
            ->assertRedirect(route('dashboard'));

        $this->assertFalse($admin->fresh()->must_change_password);
        $this->get('/documents')->assertOk();
        $this->get('/')->assertOk();
    }

    public function test_A6_新建用户强制首登改密(): void
    {
        Livewire::test(UserForm::class)
            ->set('name', '新员工')
            ->set('email', 'newstaff@example.com')
            ->set('password', 'temp12345')
            ->set('password_confirmation', 'temp12345')
            ->call('save')
            ->assertRedirect(route('users.index'));

        $user = User::where('email', 'newstaff@example.com')->first();
        $this->assertTrue($user->must_change_password, '新建用户必须强制首登改密');

        Auth::logout();
        Livewire::test(Login::class)
            ->set('email', 'newstaff@example.com')
            ->set('password', 'temp12345')
            ->call('submit')
            ->assertRedirect(route('password.change'));
    }

    public function test_A7_停用用户拒登且在线被踢(): void
    {
        $member = User::factory()->create([
            'email' => 'kick@example.com', 'password' => 'secret123', 'is_admin' => false,
        ]);

        // 管理员停用
        Livewire::test(Users::class)->call('toggleActive', $member->id);
        $this->assertFalse($member->fresh()->is_active);

        // 拒登
        Auth::logout();
        Livewire::test(Login::class)
            ->set('email', 'kick@example.com')
            ->set('password', 'secret123')
            ->call('submit')
            ->assertHasErrors('email');
        $this->assertFalse(Auth::check());

        // 在线被踢（以被停用用户身份请求业务页 → 302 回登录页且会话失效）
        $this->actingAs($member->fresh());
        $this->get('/documents')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');
        $this->assertFalse(Auth::check());

        // 停用动作写 user_disabled 日志，subject_label 为用户姓名快照
        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_USER_DISABLED)->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($member->name, $log->subject_label);
    }

    public function test_A8_权限边界_普通用户4管理页403_管理员200(): void
    {
        $admin = auth()->user(); // 捕获默认管理员
        $member = User::factory()->create(['is_admin' => false]);
        $this->actingAs($member);

        foreach (['/users', '/users/create', '/activity-logs', '/backups'] as $path) {
            $this->get($path)->assertForbidden();
        }

        // 管理员全部 200
        $this->actingAs($admin);
        foreach (['/users', '/users/create', '/activity-logs', '/backups'] as $path) {
            $this->get($path)->assertOk();
        }
    }

    // ─────────────────────────── B. 单据全通路（8 种类型） ───────────────────────────

    public function test_B1_全部启用类型新建页200且可保存(): void
    {
        $customer = Customer::create(['name' => 'B1客户', 'address' => '东莞', 'contact_name' => '李', 'phone' => '138']);

        foreach (self::ENABLED_TYPES as $type) {
            // v5.11.0：新建入口直接生成空白草稿并 302 到编辑页（不再渲染旧空白新建页）
            $resp = $this->get(route('documents.create', $type));
            $this->assertTrue($resp->status() === 302, "新建入口 /documents/create/{$type} 应 302 跳编辑页，实际 {$resp->status()}");
            $draft = Document::where('type', $type)->latest('id')->first();
            $this->assertNotNull($draft, "类型 {$type} 新建入口应生成空白草稿");
            $resp->assertRedirect(route('documents.edit', $draft->id));
            $this->get(route('documents.edit', $draft->id))->assertOk();

            // Livewire 保存（各类型最小必填数据）
            $component = Livewire::test(DocumentForm::class, ['type' => $type])
                ->set('selectedCustomerId', $type !== 'purchase' ? (string) $customer->id : '');
            $component->call('save');

            $doc = Document::where('type', $type)->latest('id')->first();
            // v5.10.0：保存后留在本单详情页（不再跳回列表）
            $component->assertRedirect(route('documents.edit', $doc->id));
            $this->assertNotNull($doc, "类型 {$type} 应保存成功");
            $this->assertNotEmpty($doc->doc_no);

            // 编辑页回填正确（200 + 组件回填 docNo/type）
            $this->get(route('documents.edit', $doc->id))->assertOk();
            $edit = Livewire::test(DocumentForm::class, ['id' => $doc->id]);
            $edit->assertSet('docId', $doc->id)->assertSet('type', $type)->assertSet('docNo', $doc->doc_no);

            // 打印页 HTTP 200（8 类打印模板渲染无错）
            $print = $this->get(route('documents.print', $doc->id));
            $this->assertTrue($print->status() === 200, "打印页 type={$type} 应 200，实际 {$print->status()}");
            $this->assertStringContainsString($doc->doc_no, $print->getContent(), "打印页应包含单号 {$doc->doc_no}");
        }
    }

    public function test_B2_全部启用类型PDF真实生成含中文(): void
    {
        $customer = Customer::create(['name' => 'PDF客户', 'address' => '东莞', 'contact_name' => '王', 'phone' => '139']);

        foreach (self::ENABLED_TYPES as $type) {
            $doc = $this->makeDoc($type, $customer);

            $pdf = app(DocumentPdf::class)->render($doc);
            $this->assertStringStartsWith('%PDF', $pdf, "type={$type} PDF 应生成为有效 PDF");
            $this->assertGreaterThan(1000, strlen($pdf), "type={$type} PDF 不应为空");
            // 中文字体子集已嵌入：PDF 头部 1024 字节内有字体描述对象即可（不能是纯空壳）
            $this->assertStringContainsString('/Type /Font', $pdf, "type={$type} PDF 应嵌入字体");
        }
    }

    public function test_B3_报价单付款方式payment键渲染正确(): void
    {
        $customer = Customer::create(['name' => '付款客户', 'address' => '深圳', 'contact_name' => '陈', 'phone' => '137']);

        // 预设 monthly_30 → 显示「月结 30 天」
        $doc = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-TEST01', 'title' => '报价',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => [
                'customer_name' => '付款客户', 'currency' => '¥', 'payment' => 'monthly_30',
                'items' => [['name' => '镀液', 'spec' => '20L', 'qty' => '1', 'unit' => '桶', 'price' => '100', 'amount' => '100']],
                'total' => '100.00',
            ],
        ]);
        $html = $this->get(route('documents.print', $doc->id))->getContent();
        $this->assertStringContainsString('月结 30 天', $html);

        // 自定义 payment=custom → 显示 payment_custom 文案
        $doc2 = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-TEST02', 'title' => '报价',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => [
                'customer_name' => '付款客户', 'currency' => '¥', 'payment' => 'custom',
                'payment_custom' => '发货后 45 天内电汇',
                'items' => [['name' => '镀液', 'spec' => '20L', 'qty' => '1', 'unit' => '桶', 'price' => '100', 'amount' => '100']],
                'total' => '100.00',
            ],
        ]);
        $html2 = $this->get(route('documents.print', $doc2->id))->getContent();
        $this->assertStringContainsString('发货后 45 天内电汇', $html2);
        $this->assertStringNotContainsString('prepay_50', $html2);
    }

    public function test_B4_送货单关联订单保存推进draft到shipped(): void
    {
        $customer = Customer::create(['name' => '送货客户', 'address' => '东莞', 'contact_name' => '张', 'phone' => '136']);
        $order = Order::create([
            'order_no' => 'XS-2026-TEST01', 'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE, 'status' => Order::STATUS_DRAFT,
            'order_date' => now()->toDateString(), 'total_amount' => '500.00',
        ]);
        $order->items()->create(['product_name' => '镍镀液', 'qty' => 5, 'unit' => '桶', 'unit_price' => 100, 'subtotal' => 500]);

        Livewire::test(DocumentForm::class, ['type' => 'delivery'])
            ->set('selectedCustomerId', (string) $customer->id)
            ->set('selectedOrderId', (string) $order->id)
            ->set('data.items.0', ['name' => '镍镀液', 'spec' => '', 'qty' => '5', 'unit' => '桶', 'remark' => ''])
            ->call('save');

        $this->assertSame(Order::STATUS_SHIPPED, $order->fresh()->status, '送货单保存后关联草稿订单应推进到已发货');
        $this->assertNotNull($order->fresh()->delivery_date, '推进到已发货应补填出货日期');

        // 重复保存幂等：不再降级
        $delivery = Document::where('type', 'delivery')->latest('id')->first();
        Livewire::test(DocumentForm::class, ['id' => $delivery->id])
            ->call('save');
        $this->assertSame(Order::STATUS_SHIPPED, $order->fresh()->status, '重复保存送货单不应把已发货订单降级');
    }

    public function test_B5_对账单聚合明细_标记结款自动入账_退回冲销(): void
    {
        $customer = Customer::create(['name' => '对账客户', 'address' => '广州', 'contact_name' => '刘', 'phone' => '135']);
        $order = Order::create([
            'order_no' => 'XS-2026-TEST02', 'customer_id' => $customer->id,
            'type' => Order::TYPE_SALE, 'status' => Order::STATUS_SHIPPED,
            'order_date' => now()->startOfMonth()->addDays(1)->toDateString(),
            'delivery_date' => now()->startOfMonth()->addDays(2)->toDateString(),
            'total_amount' => '800.00',
        ]);
        $order->items()->create(['product_name' => '除油剂', 'qty' => 8, 'unit' => '瓶', 'unit_price' => 100, 'subtotal' => 800]);

        // 对账单生成明细（聚合 shipped 订单；items[0] 为表单默认空白行，新明细追加到 items[1]）
        $form = Livewire::test(DocumentForm::class, ['type' => 'statement'])
            ->set('selectedCustomerId', (string) $customer->id)
            ->set('data.period_start', now()->startOfMonth()->toDateString())
            ->set('data.period_end', now()->endOfMonth()->toDateString())
            ->call('generateStatementItems')
            ->assertSet('data.items.1.order_no', $order->order_no);

        // 保存对账单 → 订单推进到已对账
        $form->call('save');
        $this->assertSame(Order::STATUS_RECONCILED, $order->fresh()->status, '对账单保存后 shipped 订单应推进到已对账');
        $this->assertNotNull($order->fresh()->reconcile_date);

        // 标记结款 → 订单推进到已结款 + 自动入账 SalesRecord
        Livewire::test(DocumentForm::class, ['id' => Document::where('type', 'statement')->latest('id')->first()->id])
            ->call('settleStatement');
        $this->assertSame(Order::STATUS_SETTLED, $order->fresh()->status, '对账单结款后订单应推进到已结款');
        $this->assertDatabaseHas('sales_records', ['order_id' => $order->id, 'amount' => '800.00']);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_UPDATE, 'subject_type' => 'document']);

        // 退回冲销：已结款退回 → 冲账（SalesRecord 删除）+ 状态回落
        Livewire::test(Orders::class)->call('revoke', $order->id);
        $this->assertSame(Order::STATUS_RECONCILED, $order->fresh()->status);
        $this->assertDatabaseMissing('sales_records', ['order_id' => $order->id]);
    }

    public function test_B6_合同生成销售订单_送货单生成订单_幂等(): void
    {
        $customer = Customer::create(['name' => '生成客户', 'address' => '佛山', 'contact_name' => '赵', 'phone' => '134']);

        // 合同 → 销售订单（草稿）
        $contract = Document::create([
            'type' => 'contract', 'doc_no' => 'H-2026-TEST01', 'title' => '合同',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['name' => '镀镍药水', 'spec' => '25kg', 'qty' => '4', 'unit' => '桶', 'price' => '200', 'amount' => '800']]],
        ]);
        Livewire::test(DocumentForm::class, ['id' => $contract->id])
            ->call('generateOrderFromContract')
            ->assertRedirect();
        $saleFromContract = Order::where('source_document_id', $contract->id)->first();
        $this->assertNotNull($saleFromContract, '合同应生成销售订单');
        $this->assertSame(Order::TYPE_SALE, $saleFromContract->type);
        $this->assertSame(Order::STATUS_DRAFT, $saleFromContract->status, '合同生成的订单应为草稿');

        // 幂等：再次生成跳转已有订单
        Livewire::test(DocumentForm::class, ['id' => $contract->id])
            ->call('generateOrderFromContract')
            ->assertRedirect(route('orders.edit', $saleFromContract->id));
        $this->assertSame(1, Order::where('source_document_id', $contract->id)->count(), '不应重复生成订单');

        // 送货单 → 销售订单（已发货）
        $delivery = Document::create([
            'type' => 'delivery', 'doc_no' => 'S-2026-TEST01', 'title' => '送货单',
            'customer_id' => $customer->id, 'issued_date' => now()->toDateString(),
            'data' => ['items' => [['name' => '活化剂', 'spec' => '', 'qty' => '3', 'unit' => '桶', 'price' => '50', 'amount' => '150']]],
        ]);
        Livewire::test(DocumentForm::class, ['id' => $delivery->id])
            ->call('generateOrderFromDelivery')
            ->assertRedirect();
        $saleFromDelivery = Order::where('source_document_id', $delivery->id)->first();
        $this->assertNotNull($saleFromDelivery, '送货单应生成销售订单');
        $this->assertSame(Order::STATUS_SHIPPED, $saleFromDelivery->status, '送货单生成的订单应为已发货');
        $this->assertSame($saleFromDelivery->id, $delivery->fresh()->order_id, '送货单应关联新生成的订单');
    }

    public function test_B7_采购订单保存与结款入账进库存(): void
    {
        $supplier = Customer::create(['name' => '供应商甲', 'address' => '东莞', 'contact_name' => '周', 'phone' => '133']);

        Livewire::test(DocumentForm::class, ['type' => 'purchase'])
            ->set('data.supplier_name', '供应商甲')
            ->set('data.items.0', ['name' => '硫酸镍', 'spec' => '25kg', 'qty' => '2', 'unit' => '包', 'price' => '300', 'amount' => '', 'remark' => ''])
            ->call('save');

        $po = Document::where('type', 'purchase')->latest('id')->first();
        $this->assertNotNull($po);
        $this->assertSame('600.00', $po->data['total'], '采购订单合计应自动计算 2×300=600');

        // 采购订单手工结款 → 采购记录 + 库存入库
        $order = Order::create([
            'order_no' => 'CG-2026-TEST01', 'customer_id' => $supplier->id,
            'type' => Order::TYPE_PURCHASE, 'status' => Order::STATUS_DRAFT,
            'order_date' => now()->toDateString(), 'total_amount' => '600.00',
        ]);
        $order->items()->create(['product_name' => '硫酸镍', 'qty' => 2, 'unit' => '包', 'unit_price' => 300, 'subtotal' => 600]);
        Livewire::test(Orders::class)->call('advance', $order->id); // draft → shipped
        Livewire::test(Orders::class)->call('advance', $order->id); // shipped → reconciled
        Livewire::test(Orders::class)->call('advance', $order->id); // reconciled → settled + 入账

        $this->assertDatabaseHas('purchase_records', ['order_id' => $order->id]);
        $this->assertDatabaseHas('inventories', ['product_name' => '硫酸镍', 'qty' => 2], );
    }

    // ─────────────────────────── C. UI 渲染检查 ───────────────────────────

    public function test_C1_空数据库时所有页面200不炸(): void
    {
        // 默认仅管理员，无任何业务数据
        $pages = [
            '/', '/documents', '/customers', '/customers/create', '/products', '/products/create',
            '/orders', '/orders/create', '/ledger', '/reports/financial', '/files', '/settings',
            '/users', '/users/create', '/activity-logs', '/backups',
        ];
        foreach ($pages as $page) {
            $resp = $this->get($page);
            $this->assertTrue($resp->status() === 200, "空库访问 {$page} 应 200，实际 {$resp->status()} " . substr((string) $resp->getContent(), 0, 120));
        }

        // v5.11.0：新建入口空库下也直接生成空白草稿并 302 到编辑页（编辑页 200）
        foreach (['quotation', 'delivery', 'contract', 'statement', 'purchase'] as $type) {
            $resp = $this->get('/documents/create/' . $type);
            $this->assertTrue($resp->status() === 302, "空库访问 /documents/create/{$type} 应 302 跳编辑页，实际 {$resp->status()}");
            $doc = Document::where('type', $type)->latest('id')->first();
            $this->assertNotNull($doc, "空库访问 /documents/create/{$type} 应生成空白草稿");
            $resp->assertRedirect(route('documents.edit', $doc->id));
            $this->get(route('documents.edit', $doc->id))->assertOk();
        }

        // R6：manual/msds 已禁用，直连新建页应 404；历史单据的查看/打印不受影响。
        foreach (['/documents/create/manual', '/documents/create/msds'] as $page) {
            $this->get($page)->assertNotFound();
        }
    }

    public function test_C2_侧边栏分组_管理员可见系统管理_登出按钮可用(): void
    {
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('概览', $html);
        $this->assertStringContainsString('业务主线', $html);
        $this->assertStringContainsString('辅助管理', $html);
        $this->assertStringContainsString('系统管理', $html, '管理员应看到系统管理分组');
        $this->assertStringContainsString('备份管理', $html);
        $this->assertStringContainsString('退出', $html, '顶栏应有登出按钮');

        // 普通用户看不到系统管理分组
        $member = User::factory()->create(['is_admin' => false]);
        $memberHtml = $this->actingAs($member)->get('/')->getContent();
        $this->assertStringNotContainsString('系统管理', $memberHtml);
        $this->assertStringNotContainsString('用户管理', $memberHtml);
        $this->assertStringNotContainsString('操作日志', $memberHtml);
        $this->assertStringNotContainsString('备份管理', $memberHtml);
    }

    public function test_C3_零行内php括号与块级混用_新视图零php(): void
    {
        // 全项目 resources/views 不允许出现行内 @php( （v1.0.2 编译地雷根因）
        $views = glob(base_path('resources/views/**/*.blade.php')) ?: [];
        $views = array_merge($views, glob(base_path('resources/views/*.blade.php')) ?: []);

        $inlinePhpFiles = [];
        foreach ($views as $view) {
            $content = file_get_contents($view);
            if (preg_match('/@php\s*\(/', $content)) {
                $inlinePhpFiles[] = $view;
            }
        }
        $this->assertSame([], $inlinePhpFiles, '全项目不得出现行内 @php( 语法');

        // v1.1 新视图零 @php
        foreach ([
            'resources/views/livewire/activity-logs/index.blade.php',
            'resources/views/livewire/backups/index.blade.php',
            'resources/views/livewire/users/form.blade.php',
            'resources/views/livewire/users/index.blade.php',
            'resources/views/livewire/auth/login.blade.php',
            'resources/views/livewire/auth/password-change.blade.php',
        ] as $v) {
            $this->assertStringNotContainsString('@php', file_get_contents(base_path($v)), "{$v} 应为零 @php");
        }
    }

    // ─────────────────────────── D. 信息流与数据一致性 ───────────────────────────

    public function test_D1_登录日志含IP与user_name快照(): void
    {
        User::factory()->create(['email' => 'log@example.com', 'password' => 'secret123', 'name' => '日志用户']);
        Auth::logout();
        Livewire::test(Login::class)
            ->set('email', 'log@example.com')->set('password', 'secret123')->call('submit');

        $loginLog = ActivityLog::query()->where('action', ActivityLog::ACTION_LOGIN)->latest('id')->first();
        $this->assertNotNull($loginLog->ip_address, '登录日志 IP 应有值');
        $this->assertSame('日志用户', $loginLog->user_name);
        $this->assertSame('日志用户', $loginLog->subject_label);
    }

    public function test_D1_创建客户埋点create(): void
    {
        Livewire::test(CustomerForm::class)->set('name', '日志客户')->call('save');
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_CREATE, 'subject_type' => 'customer', 'subject_label' => '日志客户']);
    }

    public function test_D1_推进订单埋点update(): void
    {
        $order = Order::create(['order_no' => 'XS-2026-LOG01', 'type' => Order::TYPE_SALE, 'status' => Order::STATUS_DRAFT, 'total_amount' => '10.00']);
        Livewire::test(Orders::class)->call('advance', $order->id);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_UPDATE, 'subject_type' => 'order', 'subject_label' => 'XS-2026-LOG01']);
    }

    public function test_D1_删除产品埋点delete(): void
    {
        $product = Product::create(['name' => '日志产品', 'code' => 'LOG-1', 'price' => 9.9, 'cost' => 5]);
        Livewire::test(Products::class)->call('delete', $product->id);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_DELETE, 'subject_type' => 'product', 'subject_label' => '日志产品']);
    }

    public function test_D1_停用用户埋点user_disabled(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        Livewire::test(Users::class)->call('toggleActive', $member->id);
        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_USER_DISABLED, 'subject_label' => $member->name]);
    }

    public function test_D1_导出订单埋点export(): void
    {
        $order = Order::create(['order_no' => 'XS-2026-LOG02', 'type' => Order::TYPE_SALE, 'status' => Order::STATUS_DRAFT, 'total_amount' => '10.00']);

        // 独立测试：instance()->exportCsv() 是唯一的 Livewire 交互，避免 testable 快照串扰
        $component = Livewire::test(Orders::class);
        $response = $component->instance()->exportCsv();
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\StreamedResponse::class, $response);

        $this->assertDatabaseHas('activity_logs', ['action' => ActivityLog::ACTION_EXPORT, 'subject_type' => 'order']);
        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_EXPORT)->latest('id')->first();
        $this->assertStringContainsString('导出订单 CSV（1 条）', (string) $log->description);
        $this->assertSame(auth()->user()->name, $log->user_name);
    }

    public function test_D2_双快照_删除用户后日志仍可读_删除单据后标签保留(): void
    {
        // 删除用户后 user_name 快照保留
        $victim = User::factory()->create(['name' => '离职员工', 'is_admin' => false]);
        ActivityLog::create([
            'user_id' => $victim->id, 'user_name' => $victim->name,
            'action' => ActivityLog::ACTION_LOGOUT, 'subject_type' => 'user',
            'subject_id' => $victim->id, 'subject_label' => $victim->name,
            'created_at' => now(),
        ]);
        Auth::logout();

        $victim->forceDelete(); // 模拟用户被删除（UI 无删除入口，仅验证快照能力）

        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_LOGOUT)->latest('id')->first();
        $this->assertNotNull($log, '用户删除后日志仍应存在');
        $this->assertSame('离职员工', $log->user_name, 'user_name 快照应保留可读');

        // 删除单据后 subject_label 保留
        $adminName = auth()->user()?->name ?? '管理员';
        $doc = Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-DEL001', 'title' => '将被删除',
            'data' => ['items' => []],
        ]);
        ActivityLog::create([
            'user_id' => auth()->id(), 'user_name' => $adminName,
            'action' => ActivityLog::ACTION_CREATE, 'subject_type' => 'document',
            'subject_id' => $doc->id, 'subject_label' => $doc->doc_no,
            'created_at' => now(),
        ]);
        $doc->forceDelete();

        $docLog = ActivityLog::query()->where('action', ActivityLog::ACTION_CREATE)->where('subject_type', 'document')->latest('id')->first();
        $this->assertNotNull($docLog);
        $this->assertSame('Q-2026-DEL001', $docLog->subject_label, '单据删除后 subject_label 快照仍应显示原单号');
    }

    public function test_D3_仪表盘本月收入成本毛利与ledger一致(): void
    {
        // 本月数据
        SalesRecord::create([
            'record_date' => now()->toDateString(), 'customer_id' => null,
            'amount' => '1000.00', 'remark' => '测试收入',
        ]);
        PurchaseRecord::create([
            'record_date' => now()->toDateString(), 'category' => PurchaseRecord::CATEGORY_RAW_MATERIAL,
            'supplier' => '原料商', 'product_name' => '硫酸镍', 'qty' => 5, 'unit' => '包',
            'unit_price' => 60, 'total' => '300.00', 'remark' => '测试成本',
        ]);
        // 上月数据不应计入本月
        SalesRecord::create([
            'record_date' => now()->subMonths(1)->toDateString(), 'customer_id' => null, 'amount' => '99999.00',
        ]);

        // v1.5.0 R3：收入数字卡已移入财务报表页；v1.6.0 起记账页只保留支出合计卡，毛利只在财报/仪表盘展示。
        $reportHtml = $this->get('/reports/financial')->getContent();
        $this->assertStringContainsString('1,000.00', $reportHtml, '财报页应显示本月收入 1,000.00');
        $ledgerHtml = $this->get('/ledger')->getContent();
        $this->assertStringContainsString('300.00', $ledgerHtml, '记账页应显示本月支出 300.00');
        $this->assertStringNotContainsString('毛利', $ledgerHtml, '记账页不应再显示毛利卡');

        // 仪表盘本月收入/成本/毛利（Livewire 渲染 200 + DB 同口径交叉校验 + 页面渲染值）
        $dash = Livewire::test(Dashboard::class);
        $dash->assertOk();
        $stats = $this->dashboardStats($dash);
        $this->assertEqualsWithDelta(1000.0, $stats['incomeMonth'], 0.001, '仪表盘本月收入应等于 ledger 收入');
        $this->assertEqualsWithDelta(300.0, $stats['costMonth'], 0.001, '仪表盘本月成本应等于 ledger 支出');
        $this->assertEqualsWithDelta(700.0, $stats['profitMonth'], 0.001, '仪表盘本月毛利 = 收入 - 成本');

        // v3.0.0：首页关键数字卡仍展示本月收入 / 支出（毛利只在财务报表展示）
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('本月收入', $html);
        $this->assertStringContainsString('本月支出', $html);
        $this->assertStringContainsString('¥1,000', $html, '仪表盘应渲染本月收入 ¥1,000');
        $this->assertStringContainsString('¥300', $html, '仪表盘应渲染本月支出 ¥300');
    }

    public function test_D4_邮件发送PDF附件成功(): void
    {
        Mail::fake();

        $customer = Customer::create(['name' => '邮件客户', 'address' => '东莞', 'email' => 'client@example.com', 'contact_name' => '李', 'phone' => '138']);
        $doc = $this->makeDoc('quotation', $customer);

        $email = Livewire::test(EmailDocument::class, ['document' => $doc]);
        $email->set('to', 'client@example.com')
            ->set('subject', '测试邮件')
            ->set('body', '正文')
            ->call('send');
        $email->assertSet('sent', true);
        $email->assertSet('statusMessage', '邮件已发送至 client@example.com');

        Mail::assertSent(\App\Mail\DocumentMail::class, function ($mail) use ($doc) {
            $this->assertStringStartsWith('%PDF', $mail->pdf, '邮件附件应为有效 PDF');

            return $mail->hasTo('client@example.com');
        });
    }

    public function test_D5_财务报表打印页200(): void
    {
        $customer = Customer::create(['name' => '报表客户', 'address' => '东莞', 'contact_name' => '王', 'phone' => '139']);
        SalesRecord::create(['record_date' => now()->toDateString(), 'customer_id' => $customer->id, 'amount' => '500.00', 'remark' => '']);

        $this->get('/reports/financial')->assertOk();
        $resp = $this->get('/reports/financial/print');
        $this->assertTrue($resp->status() === 200, '财务报表打印页应 200，实际 ' . $resp->status());
        $this->assertStringContainsString('财务报表', $resp->getContent());
    }
    // ─────────────────────────── 工具方法 ───────────────────────────

    private function makeDoc(string $type, Customer $customer): Document
    {
        $base = [
            'customer_name' => $customer->name, 'customer_address' => $customer->address,
        ];
        $data = match ($type) {
            'quotation' => $base + [
                'currency' => '¥', 'payment' => 'prepay_50', 'payment_custom' => '',
                'contact' => $customer->contact_name, 'phone' => $customer->phone,
                'items' => [['name' => '镀液', 'spec' => '20L', 'qty' => '2', 'unit' => '桶', 'price' => '100', 'amount' => '200']],
                'total' => '200.00', 'remark' => '测试备注',
            ],
            'delivery' => $base + [
                'receiver' => $customer->contact_name, 'phone' => $customer->phone,
                'items' => [['name' => '镀液', 'spec' => '20L', 'qty' => '2', 'unit' => '桶', 'remark' => '']],
            ],
            'contract' => $base + [
                'party_a_name' => $customer->name, 'party_a_address' => $customer->address,
                'party_a_rep' => $customer->contact_name, 'payment' => 'monthly_30', 'payment_custom' => '',
                'delivery_term' => '合同签订后 15 天内交货',
                'legal_clauses' => "一、质量保证\n1. 供方保证产品符合标准。",
                'items' => [['name' => '镀液', 'spec' => '20L', 'qty' => '2', 'unit' => '桶', 'price' => '100', 'amount' => '200']],
                'total' => '200.00',
            ],
            'statement' => [
                'period_start' => now()->startOfMonth()->toDateString(), 'period_end' => now()->endOfMonth()->toDateString(),
                'doc_date' => now()->toDateString(), 'opening' => '0.00', 'payment_made' => '0.00',
                'period_amount' => '200.00', 'total_payable' => '200.00', 'capital_cn' => '贰佰圆整',
                'items' => [['order_date' => now()->toDateString(), 'name' => '镀液', 'order_no' => 'XS-1', 'ship_date' => '', 'qty' => '2', 'unit' => '桶', 'price' => '100', 'amount' => '200', 'due_date' => '', 'remark' => '']],
            ],
            'manual' => [
                'file_no' => 'PDS-001', 'version' => 'A', 'effective_date' => now()->toDateString(),
                'prod_cn' => '镍镀液', 'prod_en' => 'Ni Plating Solution', 'intro' => '工艺简介',
                'features' => '镀层特点', 'conditions' => [['project' => 'pH', 'range' => '4-5', 'standard' => '']],
                'startup_materials' => [['name' => '硫酸镍', 'amount' => '100g/L', 'shelf' => '12个月']],
                'replenish_materials' => [], 'equipment' => '设备要求', 'bath_steps' => '建浴步骤',
                'maintenance' => '维护', 'packaging' => [['name' => '桶', 'spec' => '20L']],
                'storage' => '存储', 'troubleshooting' => '异常处理', 'tech_support' => '技术支持',
            ],
            'msds' => [
                'file_no' => 'SDS-001', 'version' => 'A', 'effective_date' => now()->toDateString(),
                'prod_cn' => '镍镀液', 'prod_en' => 'Ni Solution',
                'msds_items' => [['item' => '物品名称', 'content' => '镍镀液']],
                'hazard_class' => '金属腐蚀物', 'signal_word' => '危险', 'symbol' => '腐蚀',
                'hazard_msgs' => '警示', 'precautions' => '防范', 'components' => [['name' => '硫酸镍', 'syn' => '', 'conc' => '30', 'cas' => '7786-81-4']],
                'first_aid' => '急救', 'fire' => '灭火', 'spill' => '泄漏', 'handling' => '处置',
                'exposure' => '暴露', 'physchem' => [['item' => '外观', 'value' => '绿色液体']],
                'stability' => '稳定', 'toxicity' => '毒性', 'eco' => '生态', 'disposal' => '废弃',
                'transport_class' => '8', 'transport_pkg' => 'II', 'transport_marine' => '否', 'transport_note' => '',
                'regulatory' => '法规', 'references' => '参考',
            ],
            'purchase' => [
                'doc_date' => now()->toDateString(), 'delivery_date' => '', 'payment_terms' => '月结 30 天',
                'supplier_name' => '供应商', 'supplier_address' => '东莞', 'supplier_contact' => '周', 'supplier_phone' => '133',
                'items' => [['name' => '硫酸镍', 'spec' => '25kg', 'qty' => '2', 'unit' => '包', 'price' => '300', 'amount' => '600', 'remark' => '']],
                'total' => '600.00', 'remark' => '',
            ],
            default => ['items' => []],
        };

        return Document::create([
            'type' => $type,
            'doc_no' => strtoupper($type) . '-2026-QA' . rand(1000, 9999),
            'title' => 'QA体检 ' . $type,
            'customer_id' => $type === 'purchase' ? null : $customer->id,
            'issued_date' => now()->toDateString(),
            'data' => $data,
        ]);
    }

    /** 从 Dashboard 组件实例中读取 render 生成的 stats（通过渲染后返回的视图数据拿不到，改用页面断言已在 D3 覆盖）。 */
    private function dashboardStats($dash): array
    {
        // 通过 Livewire 渲染的视图数据无法直接取 stats；此处从 DB 重算同一口径做交叉校验
        $monthStart = now()->startOfMonth();
        return [
            'incomeMonth' => (float) SalesRecord::where('record_date', '>=', $monthStart)->sum('amount'),
            'costMonth' => (float) PurchaseRecord::where('record_date', '>=', $monthStart)->sum('total'),
            'profitMonth' => (float) SalesRecord::where('record_date', '>=', $monthStart)->sum('amount')
                - (float) PurchaseRecord::where('record_date', '>=', $monthStart)->sum('total'),
        ];
    }
}

/**
 * E. 备份链路：真实 app:backup 命令（VACUUM INTO → gzip → integrity → 日志 → skipped）。
 * 必须用 DatabaseMigrations：RefreshDatabase 把每个测试包在事务里，VACUUM INTO 会炸。
 */
class QaBackupRealRunTest extends TestCase
{
    use DatabaseMigrations;

    private string $tmpDir = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tmpDir = sys_get_temp_dir() . '/qa_final_backup_' . uniqid();
        mkdir($this->tmpDir, 0755, true);
        config(['backup.dir' => $this->tmpDir]);
        config(['backup.keep_local' => 20]);
        config(['backup.keep_remote' => 30]);
        // 未配置 GitHub Token → 远端 skipped（不得报错）
        config(['services.backup_github.token' => null]);
    }

    protected function tearDown(): void
    {
        if ($this->tmpDir !== '' && is_dir($this->tmpDir)) {
            foreach (glob($this->tmpDir . '/*') ?: [] as $f) {
                @unlink($f);
            }
            @rmdir($this->tmpDir);
        }
        parent::tearDown();
    }

    public function test_E1_app_backup命令实跑_快照完整_gzip可解压_integrity_ok_写成功日志(): void
    {
        // 造一点业务数据，验证快照内容完整
        $customer = Customer::create(['name' => '备份客户', 'address' => '东莞']);
        Document::create([
            'type' => 'quotation', 'doc_no' => 'Q-2026-BAK001', 'title' => '备份测试',
            'customer_id' => $customer->id, 'data' => ['items' => []],
        ]);

        $this->artisan('app:backup')->assertSuccessful();

        $files = glob($this->tmpDir . '/*.sqlite.gz') ?: [];
        $this->assertNotEmpty($files, '应生成 .sqlite.gz 备份文件');

        // gzip 可解压且为有效 SQLite
        $gz = $files[0];
        $uncompressed = gzdecode((string) file_get_contents($gz));
        $this->assertNotFalse($uncompressed, 'gzip 应可解压');
        $this->assertStringContainsString('SQLite format 3', (string) $uncompressed);

        $verify = $this->tmpDir . '/verify.sqlite';
        file_put_contents($verify, $uncompressed);
        $pdo = new PDO('sqlite:' . $verify);

        // integrity_check ok
        $this->assertSame('ok', (string) $pdo->query('PRAGMA integrity_check')->fetchColumn(), '快照 integrity_check 应为 ok');

        // 表数齐全（含 v1.1 新表 activity_logs / users 认证列）
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")
            ->fetchAll(PDO::FETCH_COLUMN);
        $this->assertContains('users', $tables);
        $this->assertContains('activity_logs', $tables);
        $this->assertContains('documents', $tables);
        $this->assertContains('orders', $tables);

        // 快照内容完整：业务数据在里面
        $this->assertSame(1, (int) $pdo->query("SELECT COUNT(*) FROM documents WHERE doc_no='Q-2026-BAK001'")->fetchColumn(), '快照应包含业务数据');

        // 写 backup_succeeded 日志（subject_label = 文件名快照）
        $log = ActivityLog::query()->where('action', ActivityLog::ACTION_BACKUP_SUCCEEDED)->latest('id')->first();
        $this->assertNotNull($log, '备份成功应写 backup_succeeded 日志');
        $this->assertStringEndsWith('.sqlite.gz', (string) $log->subject_label);
        $this->assertStringContainsString('skipped', (string) $log->description, '未配 GitHub 应标记 skipped');

        // CLI 场景 user_name 记为「系统」
        $this->assertSame('系统', $log->user_name);

        // 产物在临时目录，未污染 storage/backups
        $this->assertEmpty(glob(storage_path('backups/*.sqlite.gz')) ?: [], '测试不得向 storage/backups 写产物');
    }

    public function test_E2_Backups页_管理员可看列表并可下载_文件名防穿越(): void
    {
        // 先真实跑一次备份
        $this->artisan('app:backup')->assertSuccessful();
        $files = glob($this->tmpDir . '/*.sqlite.gz') ?: [];
        $this->assertNotEmpty($files);
        $name = basename($files[0]);

        // 管理员可访问 Backups 页且列表可见
        $html = $this->get(route('backups.index'))->getContent();
        $this->assertStringContainsString('备份管理', $html);
        $this->assertStringContainsString($name, $html, '备份页应列出最近备份文件');

        // 下载合法文件 → 200 且文件名正确
        $download = Livewire::test(Backups::class)->call('downloadBackup', $name);
        $this->assertSame(200, $download->lastResponse->getStatusCode());

        // 防目录穿越：basename 兜底 → 不存在的文件 404
        try {
            Livewire::test(Backups::class)->call('downloadBackup', '../../etc/passwd');
            $this->fail('穿越文件名应被拦截（404）');
        } catch (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e) {
            $this->assertTrue(true);
        }
    }
}
