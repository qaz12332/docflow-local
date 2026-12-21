<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\ConsumptionRecord;
use App\Models\Inventory;
use App\Models\Order;
use App\Models\PurchaseRecord;
use App\Models\QuickExpenseItem;
use App\Models\SalesRecord;
use App\Support\ActivityLogger;
use App\Support\StockOrder;
use App\Traits\ExportsCsv;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Ledger extends Component
{
    use ExportsCsv;

    // 支出（花费）表单
    public ?string $exp_date = null;
    public string $exp_category = PurchaseRecord::CATEGORY_RAW_MATERIAL;
    public string $exp_party = '';
    public string $exp_product = '';
    public ?string $exp_qty = null;
    public string $exp_unit = '';
    public ?string $exp_price = null;
    public ?string $exp_amount = null;
    public string $exp_remark = '';
    // v5.8.0：当前选中常用项目是否勾了「入库」——非原材料类别记支出时据此决定是否联动库存。
    public bool $exp_inventory = false;

    // 生产消耗（领料）表单
    public ?string $con_date = null;
    public ?int $con_inventory_id = null;
    public ?string $con_qty = null;
    public string $con_remark = '';

    // 日期范围筛选（作用于收入 / 支出 / 消耗）——默认恒空，导出与明细口径不变。
    public string $filterFrom = '';
    public string $filterTo = '';
    // v5.8.0：支出明细按类别筛选（空 = 全部类别，不影响收入 / 消耗与财务口径）。
    public string $filterCategory = '';

    // v1.5.0 R2：进 / 出 / 存独立日期区间，仅约束汇总展示，不参与任何导出与财务口径。
    public string $stockFrom = '';
    public string $stockTo = '';

    // v1.7.0 R1：进/出/存品名明细展开态（normName 归一 key，null=全部收起；单值天然互斥）。
    public ?string $expandedName = null;

    // v1.7.0 R4：支出合计卡区间切换（内存态，刷新回默认月度；不写库、不碰 filterFrom/filterTo）。
    public string $expensePeriod = 'month';

    // 页内标签：仅控制视图切换，默认回到第一个标签；不参与任何记账业务数据。
    public string $activeTab = 'income';

    // 记账页重构（R1）表单组装层：仅影响表单默认值与入参，不触碰任何库存 / 财务核心逻辑。
    public string $selectedQuickItem = 'rent';
    public bool $expAmountOverridden = false;

    // v5.2.0 手机页渐进披露：默认全展开保证桌面零影响，仅 mount() 在手机路由下收起。
    public bool $expenseFormOpen = true;
    public bool $stockSectionOpen = true;

    // v1.5.0 R1：快捷项目管理弹层（纯 UI 草稿状态，保存时才写 quick_expense_items 新表）。
    public bool $showQuickItemManager = false;
    public ?int $qiEditingId = null;
    public string $qiName = '';
    public string $qiCategory = PurchaseRecord::CATEGORY_OTHER;
    public bool $qiInventory = false;
    public bool $qiIsActive = true;
    public int $qiSortOrder = 0;

    // v1.5.0 R4：表格每行快速领料弹层草稿，仅组装 con_* 入参，不写库。
    public ?int $quickConsumeInventoryId = null;
    public ?string $quickConsumeQty = null;
    public string $quickConsumeRemark = '';
    public bool $showQuickConsumeModal = false;

    // v5.11.0：支出明细「编辑」弹层状态（全字段编辑；保存时自动修正库存）。
    public bool $showEditExpenseModal = false;
    public ?int $editExpenseId = null;
    public string $edit_exp_date = '';
    public string $edit_exp_category = '';
    public string $edit_exp_product = '';
    public ?string $edit_exp_qty = null;
    public string $edit_exp_unit = '';
    public ?string $edit_exp_price = null;
    public ?string $edit_exp_amount = null;
    public string $edit_exp_remark = '';
    // v5.12.0：编辑弹层「入库」勾选（唯一决定是否联动库存）
    public bool $edit_exp_inventory = false;
    public bool $editExpAmountOverridden = false;

    public function mount(): void
    {
        $this->exp_date = now()->format('Y-m-d');
        $this->con_date = now()->format('Y-m-d');
        // R2：进 / 出 / 存默认本月 1 号至今天；与 filterFrom/filterTo 完全隔离。
        $this->stockFrom = now()->startOfMonth()->format('Y-m-d');
        $this->stockTo = now()->format('Y-m-d');
        // 首屏默认「房租 + 金额」：只组装表单默认值，不写库。
        $this->selectQuickItem('rent');

        // v5.2.0：手机端首屏只留 CTA 与快捷项；桌面端沿用 v5.1.1 的全展开形态。
        if (request()->routeIs('mobile.ledger')) {
            $this->expenseFormOpen = false;
            $this->stockSectionOpen = false;
        }
    }

    /**
     * 切换记账管理页内标签。只接受白名单标签，非法值回落到默认（收入）标签。
     * 不改动任何表单、列表与记账业务逻辑。
     */
    public function setActiveTab(string $tab): void
    {
        $this->activeTab = in_array($tab, ['income', 'expense', 'consumption'], true) ? $tab : 'income';
    }

    /**
     * 读取常用项目快捷按钮清单：运行期以 quick_expense_items 表为准，表空/异常回落 config。
     *
     * 数组键沿用稳定业务键 item_key（种子键与 config 键一致），值结构与 config 逐字段兼容；
     * product 与 category_label 由 category/name 现算派生，不存冗余列，保证 selectQuickItem 的逻辑不变。
     *
     * @return array<string, array{label: string, product: string, category: string, inventory: bool, category_label: string}>
     */
    public function quickItems(): array
    {
        try {
            $rows = QuickExpenseItem::activeOrdered()->get();
        } catch (\Throwable $e) {
            $rows = collect(); // 表缺失/查询异常 → 回落默认清单，保证按钮条不空白。
        }

        $items = [];
        foreach ($rows as $row) {
            $category = array_key_exists($row->category, PurchaseRecord::$categoryLabels)
                ? (string) $row->category
                : PurchaseRecord::CATEGORY_OTHER;
            $manual = in_array($category, [
                PurchaseRecord::CATEGORY_RAW_MATERIAL,
                PurchaseRecord::CATEGORY_OTHER,
            ], true);

            $items[(string) $row->item_key] = [
                'id' => (int) $row->id,
                'label' => (string) $row->name,
                // 点击带出规则与 v1.4 逐字一致：原料/其他清空，其余带出显示名。
                'product' => $manual ? '' : (string) $row->name,
                'category' => $category,
                'inventory' => (bool) $row->inventory,
                'is_active' => (bool) $row->is_active,
                'sort_order' => (int) $row->sort_order,
                'category_label' => PurchaseRecord::$categoryLabels[$category],
            ];
        }

        if ($items === []) {
            $fallback = config('ledger_quick_items.items', []);
            if (is_array($fallback) && $fallback !== []) {
                session()->flash('notify', '常用项目暂不可用，已显示默认清单');

                return $fallback;
            }
        }

        return $items;
    }

    /**
     * 管理弹层列表：含停用项（按 sort_order、id），供编辑/启停/删除；仅读新表。
     *
     * @return array<int, array{id: int, item_key: string, name: string, category: string, inventory: bool, is_active: bool, sort_order: int, category_label: string}>
     */
    public function allQuickItems(): array
    {
        try {
            $rows = QuickExpenseItem::query()->orderBy('sort_order')->orderBy('id')->get();
        } catch (\Throwable $e) {
            return [];
        }

        return $rows->map(function ($row) {
            $category = array_key_exists($row->category, PurchaseRecord::$categoryLabels)
                ? (string) $row->category
                : PurchaseRecord::CATEGORY_OTHER;

            return [
                'id' => (int) $row->id,
                'item_key' => (string) $row->item_key,
                'name' => (string) $row->name,
                'category' => $category,
                'inventory' => (bool) $row->inventory,
                'is_active' => (bool) $row->is_active,
                'sort_order' => (int) $row->sort_order,
                'category_label' => PurchaseRecord::$categoryLabels[$category],
            ];
        })->all();
    }

    /**
     * 打开常用项目管理弹层（只切换 UI 状态，不写库）。
     */
    public function openQuickItemManager(): void
    {
        $this->resetQuickItemForm();
        $this->showQuickItemManager = true;
    }

    /**
     * 记账页统一「＋新建项目」入口（v1.6.0 引入，v3.0.0 改为唯一新建按钮）。
     *
     * 先显式清空草稿确保不是编辑态，再复用既有 openQuickItemManager() 打开抽屉；
     * 只切换 UI 状态，不触碰任何记账、库存与财务逻辑。
     */
    public function openNewQuickItem(): void
    {
        $this->resetQuickItemForm();
        $this->openQuickItemManager();
    }

    /**
     * 预选原材料化学品的新建入口（v2.6.0 引入；v3.0.0 起首页不再渲染该按钮）。
     *
     * 方法本身仍保留：测试与潜在调用方依赖此预选行为，且删除它不影响 UI 精简目标。
     * 复用既有抽屉与保存流程，只预选类别为原材料化学品（并同步默认的入库勾选）；
     * 预选必须放在 openQuickItemManager() 之后，因为该方法内部会再次清空草稿。
     * 不触碰任何记账、库存与财务逻辑。
     */
    public function openNewChemicalItem(): void
    {
        $this->openQuickItemManager();
        $this->qiCategory = PurchaseRecord::CATEGORY_RAW_MATERIAL;
        $this->qiInventory = true;
    }

    /**
     * 关闭管理弹层（只切换 UI 状态，不写库）。
     */
    public function closeQuickItemManager(): void
    {
        $this->showQuickItemManager = false;
    }

    /**
     * 装载某条项目到弹层草稿，准备编辑；item_key 不参与编辑，保持稳定。
     */
    public function editQuickItem(int $id): void
    {
        $row = QuickExpenseItem::findOrFail($id);
        $this->qiEditingId = (int) $row->id;
        $this->qiName = (string) $row->name;
        $this->qiCategory = array_key_exists($row->category, PurchaseRecord::$categoryLabels)
            ? (string) $row->category
            : PurchaseRecord::CATEGORY_OTHER;
        $this->qiInventory = (bool) $row->inventory;
        $this->qiIsActive = (bool) $row->is_active;
        $this->qiSortOrder = (int) $row->sort_order;
        $this->showQuickItemManager = true;
    }

    /**
     * 清空管理弹层草稿，恢复「新增」状态。
     */
    public function resetQuickItemForm(): void
    {
        $this->qiEditingId = null;
        $this->qiName = '';
        $this->qiCategory = PurchaseRecord::CATEGORY_OTHER;
        $this->qiInventory = false;
        $this->qiIsActive = true;
        $this->qiSortOrder = 0;
    }

    /**
     * 类别切换时给「是否入库」贴心默认值：原材料默认勾上，其余默认不勾（用户仍可自行改）。
     */
    public function updatedQiCategory(): void
    {
        $this->qiInventory = $this->qiCategory === PurchaseRecord::CATEGORY_RAW_MATERIAL;
    }

    /**
     * 保存常用项目：只写 quick_expense_items 新表，不触碰任何历史记录与库存。
     */
    public function saveQuickItem(): void
    {
        $this->validate([
            'qiName' => 'required|string|max:60',
            'qiCategory' => 'required|in:' . implode(',', array_keys(PurchaseRecord::$creatableCategories)),
            'qiInventory' => 'boolean',
            'qiIsActive' => 'boolean',
            'qiSortOrder' => 'nullable|integer|min:0',
        ]);

        // v5.8.0：所有类别勾选入库都生效——原材料化学品固定入库，其余类别按勾选值保存。
        $inventory = $this->qiCategory === PurchaseRecord::CATEGORY_RAW_MATERIAL
            ? true
            : (bool) $this->qiInventory;
        $payload = [
            'name' => trim($this->qiName),
            'category' => $this->qiCategory,
            'inventory' => $inventory,
            'is_active' => (bool) $this->qiIsActive,
            'sort_order' => (int) ($this->qiSortOrder ?? 0),
        ];

        if ($this->qiEditingId) {
            QuickExpenseItem::where('id', $this->qiEditingId)->update($payload); // item_key 保持不变
        } else {
            $model = QuickExpenseItem::create($payload);
            $model->update(['item_key' => 'item_' . $model->id]); // 先插后回填稳定键
        }

        $this->closeQuickItemManager();
        $this->resetQuickItemForm();
        session()->flash('notify', '常用项目已保存');
    }

    /**
     * 删除常用项目：只删新表行，历史支出与库存仍可按原记录查看/导出/回滚。
     */
    public function deleteQuickItem(int $id): void
    {
        QuickExpenseItem::where('id', $id)->delete();
        $this->resetQuickItemForm();
        session()->flash('notify', '常用项目已删除');
    }

    /**
     * 进 / 出 / 存日期区间兜底：空值回本月 1 号~今天，反向时交换，防止查全表或空白。
     */
    public function normalizeStockRange(): void
    {
        if ($this->stockFrom === '') {
            $this->stockFrom = now()->startOfMonth()->format('Y-m-d');
        }
        if ($this->stockTo === '') {
            $this->stockTo = now()->format('Y-m-d');
        }
        if ($this->stockFrom > $this->stockTo) {
            [$this->stockFrom, $this->stockTo] = [$this->stockTo, $this->stockFrom];
        }
    }

    /**
     * 进 / 出 / 存日期变更后归一化；filterFrom/filterTo 永远不受影响。
     */
    public function updatedStockFrom(): void
    {
        $this->normalizeStockRange();
    }

    /**
     * 进 / 出 / 存日期变更后归一化；filterFrom/filterTo 永远不受影响。
     */
    public function updatedStockTo(): void
    {
        $this->normalizeStockRange();
    }

    /**
     * 进/出/存分组 key：trim + 大小写归一，仅用于内存汇总展示，绝不回写历史记录。
     */
    private function normName(?string $name): string
    {
        return trim(mb_strtolower((string) $name));
    }

    /**
     * 进/出/存只读合成：库存行 ∪ 区间内入库进货品名 ∪ 区间内领料品名。
     * v5.8.0：进货侧改取 inventoryAffecting()（原材料 + 勾选入库的非原材料），不再只认原材料。
     *
     * 展示名优先 inventories.product_name，单位取 inventories.unit；
     * 当前剩余取 inventories.qty 实时值（不受日期区间影响，无库存行显示 0）。
     *
     * @return array<int, array{key: string, name: string, unit: string, in_qty: float, out_qty: float, remaining: float, inventory_id: int|null}>
     */
    public function stockRows(): array
    {
        $this->normalizeStockRange();
        // record_date 在 SQLite 中以 datetime 落库，末端补 23:59:59 才能包含「今天」的记录。
        $range = [$this->stockFrom . ' 00:00:00', $this->stockTo . ' 23:59:59'];

        // v2.7.0：qty=0 / NULL 的空库存行不参与展示（qty>0 才纳入）；
        // 有进货/领料记录的品名仍由下方 $inQty / $outQty 并入，历史账展示不受影响。
        $inventories = Inventory::query()
            ->where('qty', '>', 0)
            ->orderBy('product_name')->get()
            ->keyBy(fn ($row) => $this->normName($row->product_name));
        $inQty = [];
        $outQty = [];
        $latestName = [];
        $latestUnit = [];

        foreach (PurchaseRecord::query()->inventoryAffecting()->whereBetween('record_date', $range)->get() as $purchase) {
            $key = $this->normName($purchase->product_name);
            $inQty[$key] = ($inQty[$key] ?? 0) + (float) $purchase->qty;
            $latestName[$key] ??= (string) $purchase->product_name;
            $latestUnit[$key] ??= (string) ($purchase->unit ?? '');
        }
        foreach (ConsumptionRecord::query()->whereBetween('record_date', $range)->get() as $consumption) {
            $key = $this->normName($consumption->product_name);
            $outQty[$key] = ($outQty[$key] ?? 0) + (float) $consumption->qty;
            $latestName[$key] ??= (string) $consumption->product_name;
            $latestUnit[$key] ??= (string) ($consumption->unit ?? '');
        }

        $keys = array_unique(array_merge($inventories->keys()->all(), array_keys($inQty), array_keys($outQty)));
        $rows = [];
        foreach ($keys as $key) {
            $inv = $inventories->get($key);
            $rows[] = [
                'key' => (string) $key,
                'name' => $inv?->product_name ?? ($latestName[$key] ?? (string) $key),
                'unit' => $inv?->unit ?? ($latestUnit[$key] ?? ''),
                'in_qty' => (float) ($inQty[$key] ?? 0),
                'out_qty' => (float) ($outQty[$key] ?? 0),
                'remaining' => $inv ? (float) $inv->qty : 0.0,
                'inventory_id' => $inv?->id,
                'sort_order' => $inv?->sort_order,
            ];
        }
        // v5.3.0：手动排序（手机首页库存速览拖动）优先，未排过的行仍按名称（原逻辑）。
        usort($rows, static function (array $a, array $b): int {
            $aRank = $a['sort_order'] ?? PHP_INT_MAX;
            $bRank = $b['sort_order'] ?? PHP_INT_MAX;

            return $aRank !== $bRank ? $aRank <=> $bRank : strcmp($a['name'], $b['name']);
        });

        return $rows;
    }

    /**
     * v5.11.0：记账页「进出存」拖动排序后的落库（inventories.sort_order）。
     *
     * 与手机首页「库存速览」共用同一份逻辑（StockOrder::apply）：按传入显示顺序写入 0..n-1，
     * 只改排序列，不碰库存数量与任何业务口径；首页与记账页读同一 sort_order，处处同步。
     *
     * @param  array<int|string>  $ids
     */
    public function updateStockOrder(array $ids): void
    {
        StockOrder::apply($ids);
    }

    /**
     * v1.7.0 R1：切换进/出/存品名明细展开态。
     *
     * key 先经 normName() 归一；点同一行收起（null），点别行切换（单值天然互斥）。
     * 只改 UI 状态，不写库、不碰 filterFrom/filterTo、不改写任何 product_name。
     */
    public function toggleStockDetail(string $key): void
    {
        $key = $this->normName($key);
        $this->expandedName = $this->expandedName === $key ? null : $key;
    }

    /**
     * v1.7.0 R1：只读查询当前展开品名在 stockFrom~stockTo 区间内的进货与领料明细。
     *
     * 与 stockRows() 完全同源：同一 normName() 分组 key、同一 normalizeStockRange() 兜底、
     * 同一 from.' 00:00:00' ~ to.' 23:59:59' 拼接；进货侧同样 inventoryAffecting()（v5.8.0 起含所有入库记录），
     * 保证「汇总 50kg」与「展开明细之和 50kg」绝不打架。纯只读，不新增筛选字段。
     *
     * @return array{purchase: array<int, array<string, mixed>>, consumption: array<int, array<string, mixed>>}
     */
    public function stockDetailRows(): array
    {
        if ($this->expandedName === null || $this->expandedName === '') {
            return ['purchase' => [], 'consumption' => []];
        }

        $this->normalizeStockRange();
        $range = [$this->stockFrom . ' 00:00:00', $this->stockTo . ' 23:59:59'];

        $purchase = PurchaseRecord::query()->inventoryAffecting()
            ->whereBetween('record_date', $range)
            ->orderByDesc('record_date')->orderByDesc('id')->get()
            ->filter(fn ($r) => $this->normName($r->product_name) === $this->expandedName)
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'date' => $r->record_date?->format('Y-m-d') ?? '',
                'qty' => (float) $r->qty,
                'unit' => (string) ($r->unit ?? ''),
                'remark' => (string) ($r->remark ?? ''),
                'source' => '进货',
            ])->values()->all();

        $consumption = ConsumptionRecord::query()
            ->whereBetween('record_date', $range)
            ->orderByDesc('record_date')->orderByDesc('id')->get()
            ->filter(fn ($r) => $this->normName($r->product_name) === $this->expandedName)
            ->map(fn ($r) => [
                'id' => (int) $r->id,
                'date' => $r->record_date?->format('Y-m-d') ?? '',
                'qty' => (float) $r->qty,
                'unit' => (string) ($r->unit ?? ''),
                'remark' => (string) ($r->remark ?? ''),
                'source' => '领料',
            ])->values()->all();

        return ['purchase' => $purchase, 'consumption' => $consumption];
    }

    /**
     * v1.7.0 R1：删除明细中的一笔进货。薄包装，仅委托原封不动的 deleteExpense()；
     * 库存回滚与埋点全走核心，expandedName 保持不清空，重渲染自动刷新明细与汇总。
     */
    public function deletePurchaseFromStock(int $id): void
    {
        $this->deleteExpense($id);
    }

    /**
     * v1.7.0 R1：删除明细中的一笔领料。薄包装，仅委托原封不动的 deleteConsumption()。
     */
    public function deleteConsumptionFromStock(int $id): void
    {
        $this->deleteConsumption($id);
    }

    /**
     * v1.7.0 R4：支出合计卡区间切换。白名单内存态，非法值回落月度；
     * 只影响这张卡，不写库、不写 filterFrom/filterTo、不碰原 $expense 汇总口径。
     */
    public function setExpensePeriod(string $period): void
    {
        $this->expensePeriod = in_array($period, ['month', 'quarter', 'year'], true) ? $period : 'month';
    }

    /**
     * v1.7.0 R4：支出卡「至今」区间。
     * month=本月1号、quarter=本季首月1号、year=本年1月1号，上界统一今天 23:59:59。
     * 纯 now() 现算、只读；与 filterFrom/filterTo、stockFrom/stockTo 三套日期互不污染。
     *
     * @return array{0: string, 1: string}
     */
    public function expensePeriodRange(): array
    {
        $start = match ($this->expensePeriod) {
            'quarter' => now()->startOfQuarter(),
            'year' => now()->startOfYear(),
            default => now()->startOfMonth(),
        };

        return [$start->format('Y-m-d') . ' 00:00:00', now()->format('Y-m-d') . ' 23:59:59'];
    }

    /**
     * v1.7.0 R4：只读分类聚合，供支出合计卡预览。
     *
     * label 走 $categoryLabels 10 键映射兼容旧 code（水电/日常用品仍显示原名）；
     * 按金额降序、跳过 <=0 的类别，total=各类金额之和，percent 保留 1 位小数。
     * 独立查询，不复用也不改动 render() 的 $expense，财务/导出/打印零影响。
     *
     * @return array{period: string, total: float, rows: array<int, array{code: string, label: string, amount: float, percent: float}>}
     */
    public function categoryBreakdown(): array
    {
        [$from, $to] = $this->expensePeriodRange();
        $rows = PurchaseRecord::query()
            ->whereBetween('record_date', [$from, $to])
            ->selectRaw('category, SUM(total) as amount')
            ->groupBy('category')
            ->orderByDesc('amount')
            ->get();

        $total = (float) $rows->sum('amount');
        $out = [];
        foreach ($rows as $r) {
            $amount = (float) $r->amount;
            if ($amount <= 0) {
                continue;
            }
            $code = (string) $r->category;
            $out[] = [
                'code' => $code,
                'label' => PurchaseRecord::$categoryLabels[$code] ?? $code,
                'amount' => $amount,
                'percent' => $total > 0 ? round($amount / $total * 100, 1) : 0.0,
            ];
        }

        return ['period' => $this->expensePeriod, 'total' => $total, 'rows' => $out];
    }

    /**
     * 打开某库存行的快速领料弹层（只填数量，日期默认今天，备注可选）。
     */
    public function openQuickConsumption(int $inventoryId): void
    {
        $this->quickConsumeInventoryId = $inventoryId;
        $this->quickConsumeQty = null;
        $this->quickConsumeRemark = '';
        $this->con_date = now()->format('Y-m-d');
        $this->showQuickConsumeModal = true;
    }

    /**
     * 关闭快速领料弹层并清草稿（不写库）。
     */
    public function closeQuickConsumeModal(): void
    {
        $this->showQuickConsumeModal = false;
        $this->reset(['quickConsumeInventoryId', 'quickConsumeQty', 'quickConsumeRemark']);
    }

    /**
     * 快速领料包装层：把弹层草稿装入 con_* 后调用原封不动的 addConsumption()。
     * 超库存时 addConsumption() 会写入 con_qty 错误，此时保留弹层让用户改数量。
     */
    public function submitQuickConsumption(): void
    {
        $this->con_inventory_id = $this->quickConsumeInventoryId;
        $this->con_qty = $this->quickConsumeQty;
        $this->con_date = $this->con_date ?: now()->format('Y-m-d');
        $this->con_remark = (string) $this->quickConsumeRemark;

        $this->addConsumption(); // 核心方法一字未改：校验 / 超库存拦截 / 扣库 / 写记录全在此。

        if (! $this->getErrorBag()->has('con_qty')) {
            $this->closeQuickConsumeModal();
        }
    }

    /**
     * v5.11.0：打开「编辑支出记录」弹层并回填全部字段（只读，不写库）。
     */
    public function openEditExpense(int $id): void
    {
        $rec = PurchaseRecord::findOrFail($id);

        $this->editExpenseId = $rec->id;
        $this->edit_exp_date = $rec->record_date?->format('Y-m-d') ?? now()->format('Y-m-d');
        $this->edit_exp_category = (string) $rec->category;
        $this->edit_exp_product = (string) $rec->product_name;
        $this->edit_exp_qty = $rec->qty !== null ? (string) $rec->qty : null;
        $this->edit_exp_unit = (string) ($rec->unit ?? '');
        $this->edit_exp_price = $rec->unit_price !== null ? (string) $rec->unit_price : null;
        $this->edit_exp_amount = $rec->total !== null ? (string) $rec->total : null;
        $this->edit_exp_remark = (string) ($rec->remark ?? '');
        $this->edit_exp_inventory = (bool) $rec->affects_inventory;
        $this->editExpAmountOverridden = false;
        $this->showEditExpenseModal = true;
        $this->resetErrorBag();
    }

    /**
     * v5.11.0：关闭编辑弹层并清空草稿（不写库）。
     */
    public function closeEditExpenseModal(): void
    {
        $this->showEditExpenseModal = false;
        $this->editExpenseId = null;
        $this->edit_exp_date = '';
        $this->edit_exp_category = '';
        $this->edit_exp_product = '';
        $this->edit_exp_qty = null;
        $this->edit_exp_unit = '';
        $this->edit_exp_price = null;
        $this->edit_exp_amount = null;
        $this->edit_exp_remark = '';
        $this->edit_exp_inventory = false;
        $this->editExpAmountOverridden = false;
        $this->resetErrorBag();
    }

    /**
     * v5.11.0：编辑弹层里的原材料金额联动（数量 / 单价变化自动回填金额，与新增支出口径一致）。
     */
    private function syncEditChemicalAmount(): void
    {
        if ($this->edit_exp_category !== PurchaseRecord::CATEGORY_RAW_MATERIAL) {
            return;
        }
        if (! is_numeric($this->edit_exp_qty) || ! is_numeric($this->edit_exp_price)) {
            return;
        }

        $this->edit_exp_amount = number_format((float) $this->edit_exp_qty * (float) $this->edit_exp_price, 2, '.', '');
        $this->editExpAmountOverridden = false;
    }

    /**
     * v5.12.0：编辑弹层里切换类别时，把入库勾选框重置为该类别默认值
     * （原材料化学品=true，其它=false），用户随后仍可手动改；与新建项目抽屉 updatedQiCategory 同口径。
     */
    public function updatedEditExpCategory(): void
    {
        $this->edit_exp_inventory = $this->edit_exp_category === PurchaseRecord::CATEGORY_RAW_MATERIAL;
    }

    public function updatedEditExpQty(): void
    {
        $this->syncEditChemicalAmount();
    }

    public function updatedEditExpPrice(): void
    {
        $this->syncEditChemicalAmount();
    }

    /**
     * 金额被手动改过 → 记下「已手动改金额」，保存时反算单价（与新增支出的 submitExpense 同口径）。
     */
    public function updatedEditExpAmount(): void
    {
        $this->editExpAmountOverridden = true;
    }

    /**
     * v5.11.0：保存支出记录编辑（全字段），并按「回滚旧库存 → 写记录 → 新影响入库」自动修正库存。
     * v5.12.0：入库与否只看 affects_inventory 勾选（原材料也可取消入库）。
     *
     * - 旧影响：affects_inventory=true 的入库记录，按旧品名/旧数量从库存扣回；
     * - 新影响：用户当前勾选决定（原材料默认勾、其它默认不勾，可手动改）；
     * - 旧库存归零且（换品名 或 不再入库）且除本记录外已无其它进货/领料引用 → 清理空库存行；
     * - 全过程包 DB::transaction，任何一步异常整体回滚。
     */
    public function saveEditExpense(): void
    {
        if (! $this->editExpenseId) {
            return;
        }

        $rec = PurchaseRecord::findOrFail($this->editExpenseId);
        $oldCategory = (string) $rec->category;

        // 类别白名单：8 类可创建类别；若该记录原本是历史兼容码（utilities/supplies）则额外保留它。
        $allowed = array_keys(PurchaseRecord::$creatableCategories);
        if (in_array($oldCategory, [PurchaseRecord::CATEGORY_UTILITIES, PurchaseRecord::CATEGORY_SUPPLIES], true)) {
            $allowed[] = $oldCategory;
        }

        $rules = [
            'edit_exp_date' => 'required|date',
            'edit_exp_category' => 'required|in:' . implode(',', $allowed),
            'edit_exp_product' => 'required|string|max:160',
            'edit_exp_unit' => 'nullable|string|max:20',
            'edit_exp_remark' => 'nullable|string',
            'edit_exp_inventory' => 'boolean',
        ];
        if ($this->edit_exp_category === PurchaseRecord::CATEGORY_RAW_MATERIAL) {
            $rules['edit_exp_qty'] = 'required|numeric|min:0.0001';
            $rules['edit_exp_price'] = 'required|numeric|min:0';
        } else {
            if ($this->edit_exp_qty === null || trim((string) $this->edit_exp_qty) === '') {
                $this->edit_exp_qty = '1';
            }
            $rules['edit_exp_qty'] = 'nullable|numeric|min:0';
            $rules['edit_exp_amount'] = 'required|numeric|min:0';
        }

        $data = $this->validate($rules);

        $newCategory = $this->edit_exp_category;
        $newProduct = trim((string) $data['edit_exp_product']);
        $newUnit = isset($data['edit_exp_unit']) ? trim((string) $data['edit_exp_unit']) : '';

        if ($newCategory === PurchaseRecord::CATEGORY_RAW_MATERIAL) {
            $qty = (float) $data['edit_exp_qty'];
            if ($this->editExpAmountOverridden && $qty > 0 && is_numeric($this->edit_exp_amount)) {
                // 手动改过金额 → 反算单价（6 位），total 取用户所见金额
                $priceRaw = number_format((float) $this->edit_exp_amount / $qty, 6, '.', '');
                $totalFormatted = number_format((float) $this->edit_exp_amount, 2, '.', '');
            } else {
                $priceRaw = (string) $data['edit_exp_price'];
                $totalFormatted = number_format($qty * (float) $priceRaw, 2, '.', '');
            }
            $newQty = $qty;
            $newQtyRaw = (string) $data['edit_exp_qty'];
            $newUnitPriceRaw = $priceRaw;
            $newTotalRaw = $totalFormatted;
        } else {
            $newQty = (float) ($data['edit_exp_qty'] ?? 1);
            $newQtyRaw = (string) ($data['edit_exp_qty'] ?? '1');
            $newUnitPriceRaw = '0';
            $newTotalRaw = number_format((float) $data['edit_exp_amount'], 2, '.', '');
        }

        $oldProduct = (string) $rec->product_name;
        $oldQty = (float) $rec->qty;
        $oldAffects = (bool) $rec->affects_inventory;
        // v5.12.0：是否入库完全由用户在弹层里勾选决定（原材料也可取消入库）。
        $newAffects = (bool) $this->edit_exp_inventory;

        $inventoryChanged = false;

        DB::transaction(function () use (
            $rec, $data, $oldProduct, $oldQty, $oldAffects,
            $newCategory, $newProduct, $newUnit, $newQty, $newQtyRaw, $newUnitPriceRaw, $newTotalRaw,
            $newAffects, &$inventoryChanged
        ) {
            // ① 回滚旧库存（旧记录原本联动库存时）
            $oldInv = null;
            if ($oldAffects && $oldQty > 0) {
                $oldInv = Inventory::where('product_name', $oldProduct)->first();
                if ($oldInv) {
                    $oldInv->qty = max(0, (float) $oldInv->qty - $oldQty);
                    $oldInv->last_updated = now();
                    $oldInv->save();
                    $inventoryChanged = true;
                }
            }

            // ② 更新支出记录全部字段（含 affects_inventory）
            $rec->update([
                'record_date' => $data['edit_exp_date'],
                'category' => $newCategory,
                'product_name' => $newProduct,
                'qty' => $newQtyRaw,
                'unit' => $newUnit !== '' ? $newUnit : null,
                'unit_price' => $newUnitPriceRaw,
                'total' => $newTotalRaw,
                'remark' => $data['edit_exp_remark'] ?? null,
                'affects_inventory' => $newAffects,
            ]);

            // ③ 按新影响加库存
            if ($newAffects && $newQty > 0) {
                $inv = Inventory::firstOrNew(['product_name' => $newProduct]);
                $inv->qty = (float) $inv->qty + $newQty;
                if ($newUnit !== '') {
                    $inv->unit = $newUnit;
                }
                $inv->last_updated = now();
                $inv->save();
                $inventoryChanged = true;
            }

            // ④ 旧库存归零后的安全清理（换品名 或 不再入库 且除本记录外无其它引用）
            if ($oldInv !== null
                && (float) $oldInv->qty <= 0
                && ($oldProduct !== $newProduct || ! $newAffects)
                && ! $this->inventoryHasRecordReferencesExcept($oldProduct, (int) $rec->id)) {
                $oldInvId = (int) $oldInv->id;
                $oldInvName = (string) $oldInv->product_name;
                $oldInv->delete();
                ActivityLogger::deleted('inventory', $oldInvId, $oldInvName);
            }
        });

        session()->flash('notify', $inventoryChanged ? '已修改支出记录（库存已更新）' : '已修改支出记录');
        $this->closeEditExpenseModal();
    }

    /**
     * v1.6.0：按选中项目给出单位建议（房租→月、化学品采购/原材料→公斤，其余→个）。
     *
     * 纯录入辅助：返回值只用于预填 exp_unit，用户可在「下拉 + 手填」框里任意覆盖。
     * 不参与 addExpense() 的任何校验与计算；v5.1.0 R1 起该建议值会随日常项目数量一并落库，
     * 仅供明细展示，绝不参与金额计算。
     */
    public function suggestedUnit(string $key, string $category): string
    {
        $config = config('ledger_quick_items.unit_suggestions', []);
        if (!is_array($config)) {
            return '个';
        }

        $byKey = $config['by_key'] ?? [];
        if (is_array($byKey) && isset($byKey[$key]) && is_string($byKey[$key])) {
            return $byKey[$key];
        }

        $byCategory = $config['by_category'] ?? [];
        if (is_array($byCategory)) {
            if (isset($byCategory[$category]) && is_string($byCategory[$category])) {
                return $byCategory[$category];
            }
            if (isset($byCategory[PurchaseRecord::CATEGORY_OTHER]) && is_string($byCategory[PurchaseRecord::CATEGORY_OTHER])) {
                return $byCategory[PurchaseRecord::CATEGORY_OTHER];
            }
        }

        return is_string($config['default'] ?? null) ? $config['default'] : '个';
    }

    /**
     * 选中一个常用项目：只把项目名 / 类别写入表单属性并清空上一次的输入，绝不写数据库。
     * 非法 key 回落到 "其他"；配置整体缺失时回落到房租，保证首屏仍是「房租 + 金额」。
     */
    public function selectQuickItem(string $key): void
    {
        $items = $this->quickItems();

        if (!array_key_exists($key, $items) || !is_array($items[$key])) {
            $key = isset($items['other']) ? 'other' : 'rent';
        }

        $item = $items[$key] ?? [
            'label' => '房租',
            'product' => '房租',
            'category' => PurchaseRecord::CATEGORY_RENT,
            'inventory' => false,
        ];

        $category = (string) ($item['category'] ?? PurchaseRecord::CATEGORY_OTHER);
        if (!array_key_exists($category, PurchaseRecord::$categoryLabels)) {
            $category = PurchaseRecord::CATEGORY_OTHER;
        }

        $this->selectedQuickItem = $key;
        $this->exp_category = $category;
        // v5.8.0：带出该项目的入库勾选值（非原材料类别记支出时据此决定是否联动库存）。
        $this->exp_inventory = (bool) ($item['inventory'] ?? false);
        $this->exp_product = (string) ($item['product'] ?? '');
        $this->exp_qty = null;
        $this->exp_unit = '';
        $this->exp_price = null;
        $this->exp_amount = null;
        $this->exp_remark = '';
        $this->expAmountOverridden = false;

        // v1.6.0：单位按项目给建议（房租→月、化学品→公斤、日常→个），用户可手填覆盖。
        // R2：普通项目默认数量 1；原材料数量仍留空由用户填写。
        // v5.1.0 R1：这两个预填值会随日常项目保存并展示，金额仍按用户填写的 exp_amount 计算。
        $this->exp_unit = $this->suggestedUnit($key, $category);
        if ($category !== PurchaseRecord::CATEGORY_RAW_MATERIAL) {
            $this->exp_qty = '1';
        }

        // v5.2.0：点快捷项即展开表单并预填，不用再点主 CTA。
        $this->expenseFormOpen = true;
    }

    /**
     * 数量变化：化学品采购时把金额自动刷成 数量 × 单价，并清除「金额被改」标记。
     */
    public function updatedExpQty(): void
    {
        $this->syncChemicalAmount();
    }

    /**
     * 单价变化：化学品采购时把金额自动刷成 数量 × 单价，并清除「金额被改」标记。
     */
    public function updatedExpPrice(): void
    {
        $this->syncChemicalAmount();
    }

    /**
     * 金额变化：仅标记用户手动改过金额；服务端自动回填不会触发本钩子。
     */
    public function updatedExpAmount(): void
    {
        $this->expAmountOverridden = true;
    }

    /**
     * 自动回填金额（只改表单属性，不写库）。
     */
    private function syncChemicalAmount(): void
    {
        if ($this->exp_category !== PurchaseRecord::CATEGORY_RAW_MATERIAL) {
            return;
        }
        if (!is_numeric($this->exp_qty) || !is_numeric($this->exp_price)) {
            return;
        }

        $this->exp_amount = number_format((float) $this->exp_qty * (float) $this->exp_price, 2, '.', '');
        $this->expAmountOverridden = false;
    }

    /**
     * 支出表单唯一提交入口：先做入参反算，再调用原封不动的 addExpense()。
     *
     * 用户填的金额即最终 total；原材料分支在 addExpense() 内按 数量 × 单价 计算 total，
     * 因此金额被改过时在此反算单价，使 total 与用户所见一致。核心公式一个字符不改。
     */
    public function submitExpense(): void
    {
        if ($this->exp_category === PurchaseRecord::CATEGORY_RAW_MATERIAL
            && $this->expAmountOverridden
            && is_numeric($this->exp_qty) && (float) $this->exp_qty > 0
            && is_numeric($this->exp_amount)) {
            $this->exp_price = number_format(
                (float) $this->exp_amount / (float) $this->exp_qty,
                6,
                '.',
                ''
            );
        }

        // 以下进入既有核心：方法体一个字符都不改。
        $this->addExpense();

        // 组装层收尾：重置标记并按当前快捷按钮恢复预填，方便连记同一项目。
        $this->expAmountOverridden = false;
        $this->selectQuickItem($this->selectedQuickItem);
    }

    /**
     * 登记支出：
     * - 原材料采购：需填数量/单价，自动算总额，并联动库存入库；
     * - 房租/水电/日常用品/其他：直接填金额（v5.1.0 R1 起数量/单位也入库供明细展示），
     *   金额始终等于用户填写的 exp_amount，不动库存、不按数量计价。
     */
    public function addExpense(): void
    {
        $rules = [
            'exp_date' => 'required|date',
            'exp_category' => 'required|in:' . implode(',', array_keys(PurchaseRecord::$categoryLabels)),
            'exp_product' => 'required|string|max:160',
            'exp_party' => 'nullable|string|max:160',
            'exp_remark' => 'nullable|string',
        ];
        if ($this->exp_category === PurchaseRecord::CATEGORY_RAW_MATERIAL) {
            $rules['exp_qty'] = 'required|numeric|min:0.0001';
            $rules['exp_unit'] = 'nullable|string|max:20';
            $rules['exp_price'] = 'required|numeric|min:0';
        } else {
            // v5.1.0 R1：日常项目数量可填但不必填；留空按 1 兼容历史录入习惯。
            // 金额口径不变：非原材料 total 仍只取用户填的 exp_amount，不做数量 × 单价。
            if ($this->exp_qty === null || trim((string) $this->exp_qty) === '') {
                $this->exp_qty = '1';
            }
            $rules['exp_qty'] = 'nullable|numeric|min:0';
            $rules['exp_unit'] = 'nullable|string|max:20';
            $rules['exp_amount'] = 'required|numeric|min:0';
        }

        $data = $this->validate($rules);

        if ($this->exp_category === PurchaseRecord::CATEGORY_RAW_MATERIAL) {
            $qty = (float) $data['exp_qty'];
            $price = (float) $data['exp_price'];
            $total = number_format($qty * $price, 2, '.', '');

            PurchaseRecord::create([
                'record_date' => $data['exp_date'],
                'category' => $this->exp_category,
                'supplier' => $data['exp_party'],
                'product_name' => $data['exp_product'],
                'qty' => $data['exp_qty'],
                'unit' => $data['exp_unit'],
                'unit_price' => $data['exp_price'],
                'total' => $total,
                'remark' => $data['exp_remark'],
                'affects_inventory' => true,
            ]);

            // 库存联动（入库增加）
            $inv = Inventory::firstOrNew(['product_name' => $data['exp_product']]);
            $inv->qty = (float) $inv->qty + $qty;
            $inv->unit = $data['exp_unit'] ?: $inv->unit;
            $inv->last_updated = now();
            $inv->save();

            $msg = '已登记原材料采购（库存已更新）';
        } else {
            // v5.1.0 R1：只把表单里已填的数量 / 单位落到支出记录，供明细展示；
            // unit_price 仍为 0、total 仍等于用户填的金额。
            // v5.8.0：非原材料按常用项目的「入库」勾选（exp_inventory）决定是否联动库存（须数量 > 0）。
            $unit = isset($data['exp_unit']) ? trim((string) $data['exp_unit']) : '';
            $willInventory = $this->exp_inventory && (float) $data['exp_qty'] > 0;
            PurchaseRecord::create([
                'record_date' => $data['exp_date'],
                'category' => $this->exp_category,
                'supplier' => $data['exp_party'],
                'product_name' => $data['exp_product'],
                'qty' => $data['exp_qty'],
                'unit' => $unit !== '' ? $unit : null,
                'unit_price' => 0,
                'total' => number_format((float) $data['exp_amount'], 2, '.', ''),
                'remark' => $data['exp_remark'],
                'affects_inventory' => $willInventory,
            ]);

            $label = PurchaseRecord::$categoryLabels[$this->exp_category] ?? $this->exp_category;
            if ($willInventory) {
                // 库存联动（入库增加）：与原材料入库口径一致
                $inv = Inventory::firstOrNew(['product_name' => $data['exp_product']]);
                $inv->qty = (float) $inv->qty + (float) $data['exp_qty'];
                $inv->unit = $unit !== '' ? $unit : $inv->unit;
                $inv->last_updated = now();
                $inv->save();

                $msg = '已登记支出：' . $label . '（库存已更新）';
            } else {
                $msg = '已登记支出：' . $label;
            }
        }

        $this->reset(['exp_party', 'exp_product', 'exp_qty', 'exp_unit', 'exp_price', 'exp_amount', 'exp_remark']);
        session()->flash('notify', $msg);
    }

    /**
     * 登记生产消耗（领料）：从库存中扣减原料，超库存报错；只动库存、不重复计入利润。
     */
    public function addConsumption(): void
    {
        $data = $this->validate([
            'con_date' => 'required|date',
            'con_inventory_id' => 'required|exists:inventories,id',
            'con_qty' => 'required|numeric|min:0.0001',
            'con_remark' => 'nullable|string',
        ]);

        $inv = Inventory::findOrFail($this->con_inventory_id);
        $qty = (float) $this->con_qty;
        if ($qty > (float) $inv->qty) {
            $this->addError('con_qty', '消耗数量（' . $qty . ' ' . ($inv->unit ?? '') . '）超过当前库存（' . (float) $inv->qty . ' ' . ($inv->unit ?? '') . '），无法登记');

            return;
        }

        $inv->qty = (float) $inv->qty - $qty;
        $inv->last_updated = now();
        $inv->save();

        ConsumptionRecord::create([
            'record_date' => $data['con_date'],
            'product_name' => $inv->product_name,
            'qty' => $this->con_qty,
            'unit' => $inv->unit,
            'remark' => $data['con_remark'],
        ]);

        $this->reset(['con_inventory_id', 'con_qty', 'con_remark']);
        session()->flash('notify', '已登记生产消耗（库存已扣减）');
    }

    /**
     * 删除一笔支出。入库（affects_inventory=true）回滚库存后，若 qty 归零且该品名已无任何
     * 进货/领料记录引用，顺手清掉这条空库存行（v2.7.0：消除进出存死数据）。
     *
     * 安全边界：仍有记录引用的品名即使 qty=0 也保留库存行（展示层过滤兜底）；
     * 未勾选入库（affects_inventory=false）的支出、qty>0 的行一律不碰。
     */
    public function deleteExpense(int $id): void
    {
        $rec = PurchaseRecord::findOrFail($id);
        $label = (string) $rec->product_name; // 删除类埋点：先取快照，后删除
        $emptyInventory = null;

        // v5.12.0：是否入库只看 affects_inventory 标记（原材料取消入库后同样不回滚）。
        $shouldRollback = (bool) $rec->affects_inventory;
        if ($shouldRollback
            && $inv = Inventory::where('product_name', $rec->product_name)->first()) {
            $inv->qty = max(0, (float) $inv->qty - (float) $rec->qty);
            $inv->last_updated = now();
            $inv->save();
            if ((float) $inv->qty <= 0) {
                $emptyInventory = $inv;
            }
        }

        $rec->delete(); // 先删记录，引用检查天然排除本次删除的记录

        if ($emptyInventory !== null && ! $this->inventoryHasRecordReferences($emptyInventory->product_name)) {
            $invId = (int) $emptyInventory->id;
            $invLabel = (string) $emptyInventory->product_name;
            $emptyInventory->delete();
            ActivityLogger::deleted('inventory', $invId, $invLabel);
        }

        ActivityLogger::deleted('ledger', $id, $label);
    }

    /**
     * v2.7.0 安全闸门：判断某品名是否还有其他进货 / 领料记录引用。
     *
     * 品名比对复用 normName()（trim + 大小写归一），与进/出/存分组口径一致；
     * 只取 product_name 列，避免整表模型入内存。任何一条记录命中即返回 true
     * ——拿不准时宁可保留库存行，也绝不破坏历史账的展示关联。
     */
    private function inventoryHasRecordReferences(?string $productName): bool
    {
        return $this->inventoryHasRecordReferencesExcept($productName, null);
    }

    /**
     * v5.11.0：同上，但可排除某条采购记录（编辑保存时「本记录」不算引用）。
     */
    private function inventoryHasRecordReferencesExcept(?string $productName, ?int $excludePurchaseRecordId): bool
    {
        $key = $this->normName($productName);
        if ($key === '') {
            return true; // 空品名不参与清理，保守保留
        }

        $purchaseQuery = PurchaseRecord::query();
        if ($excludePurchaseRecordId !== null) {
            $purchaseQuery->where('id', '!=', $excludePurchaseRecordId);
        }

        foreach ([$purchaseQuery, ConsumptionRecord::query()] as $query) {
            foreach ($query->whereNotNull('product_name')->pluck('product_name') as $name) {
                if ($this->normName((string) $name) === $key) {
                    return true;
                }
            }
        }

        return false;
    }

    public function deleteConsumption(int $id): void
    {
        $rec = ConsumptionRecord::findOrFail($id);
        // 回滚库存（把消耗的数量加回）
        if ($inv = Inventory::where('product_name', $rec->product_name)->first()) {
            $inv->qty = (float) $inv->qty + (float) $rec->qty;
            $inv->last_updated = now();
            $inv->save();
        }
        $label = $rec->product_name; // 删除类埋点：先取快照，后删除
        $rec->delete();

        ActivityLogger::deleted('ledger', $id, $label);
    }

    /**
     * 把当前日期范围约束应用到查询（record_date 介于 from~to）。
     */
    protected function applyDateRange($query): void
    {
        if ($this->filterFrom !== '') {
            $query->where('record_date', '>=', $this->filterFrom);
        }
        if ($this->filterTo !== '') {
            // record_date 按 date cast 以 Y-m-d 00:00:00 落库，「<= Y-m-d」字符串比较会漏掉当天，
            // 故上界补 23:59:59，让「至」当天包含当天记录（列表与导出同口径）。
            $query->where('record_date', '<=', $this->filterTo . ' 23:59:59');
        }
    }

    public function exportSalesCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = SalesRecord::query()->with(['customer', 'order']);
        $this->applyDateRange($query);
        $rows = $query->orderByDesc('record_date')->orderByDesc('id')->get();

        $headers = ['日期', '客户', '关联订单', '金额', '备注'];
        $data = $rows->map(fn ($r) => [
            $r->record_date,
            $r->customer->name ?? '',
            $r->order?->order_no ?? '',
            $r->amount,
            $r->remark ?? '',
        ])->all();

        ActivityLogger::exported('ledger', '导出销售收入 CSV（' . $rows->count() . ' 条）');

        return $this->csvResponse('销售收入_' . date('Ymd') . '.csv', $headers, $data);
    }

    public function exportExpenseCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = PurchaseRecord::query();
        $this->applyDateRange($query);
        // v5.8.0：与支出明细同口径应用类别筛选（空 / 非法值不影响导出）。
        if ($this->filterCategory !== '' && array_key_exists($this->filterCategory, PurchaseRecord::$categoryLabels)) {
            $query->where('category', $this->filterCategory);
        }
        $rows = $query->orderByDesc('record_date')->orderByDesc('id')->get();

        $headers = ['日期', '类别', '对象/供应商', '项目', '数量', '单位', '单价', '金额', '备注'];
        $data = $rows->map(fn ($r) => [
            $r->record_date,
            $r->categoryLabel(),
            $r->supplier ?? '',
            $r->product_name,
            $r->category === PurchaseRecord::CATEGORY_RAW_MATERIAL ? $r->qty : '',
            $r->unit ?? '',
            $r->category === PurchaseRecord::CATEGORY_RAW_MATERIAL ? $r->unit_price : '',
            $r->total,
            $r->remark ?? '',
        ])->all();

        ActivityLogger::exported('ledger', '导出支出明细 CSV（' . $rows->count() . ' 条）');

        return $this->csvResponse('支出明细_' . date('Ymd') . '.csv', $headers, $data);
    }

    public function exportConsumptionCsv(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $query = ConsumptionRecord::query();
        $this->applyDateRange($query);
        $rows = $query->orderByDesc('record_date')->orderByDesc('id')->get();

        $headers = ['日期', '原料', '消耗数量', '单位', '备注'];
        $data = $rows->map(fn ($r) => [
            $r->record_date,
            $r->product_name,
            $r->qty,
            $r->unit ?? '',
            $r->remark ?? '',
        ])->all();

        ActivityLogger::exported('ledger', '导出生产消耗 CSV（' . $rows->count() . ' 条）');

        return $this->csvResponse('生产消耗_' . date('Ymd') . '.csv', $headers, $data);
    }

    public function render(): View
    {
        $salesQuery = SalesRecord::query()->with(['customer', 'order']);
        $expenseQuery = PurchaseRecord::query();
        $conQuery = ConsumptionRecord::query();
        $this->applyDateRange($salesQuery);
        $this->applyDateRange($expenseQuery);
        $this->applyDateRange($conQuery);

        // v5.8.0：仅支出明细/支出导出按类别筛选（空 / 非法值 = 全部类别，不影响其他口径）。
        if ($this->filterCategory !== '' && array_key_exists($this->filterCategory, PurchaseRecord::$categoryLabels)) {
            $expenseQuery->where('category', $this->filterCategory);
        }

        $income = (float) (clone $salesQuery)->sum('amount');
        $expense = (float) (clone $expenseQuery)->sum('total');
        $profit = $income - $expense;

        // 应收账款（未结款销售订单：已发货 + 已对账），与仪表盘应收账龄口径一致
        $receivableOrders = Order::with('customer')
            ->where('type', Order::TYPE_SALE)
            ->where('status', '!=', Order::STATUS_SETTLED)
            ->orderByDesc('id')
            ->get();
        $receivableTotal = (float) $receivableOrders->sum('total_amount');
        $now = now();
        $receivableOrders = $receivableOrders->map(function ($o) use ($now) {
            $base = $o->reconcile_date ?? $o->order_date ?? $o->created_at;
            // 逾期天数：自对账/下单日起算「起算日 → 今天」为正。
            // Carbon 3 的 diffInDays 返回有符号差值，写成 $now->diffInDays($base) 会得到负数
            // （旧代码用 max(0, ...) 把负数夹成 0，等于把所有欠款天数都抹成 0）。
            // 与仪表盘应收账龄口径保持完全一致。
            $days = $base ? (int) round($base->diffInDays($now)) : 0;
            return [
                'id' => $o->id,
                'order_no' => $o->order_no,
                'customer_name' => $o->customer?->name ?? '—',
                'amount' => (float) $o->total_amount,
                'status' => $o->status,
                'status_label' => Order::statusLabel($o->status),
                'days' => $days,
            ];
        });

        $sales = $salesQuery->orderByDesc('record_date')->orderByDesc('id')->limit(50)->get();
        // v5.8.0：支出明细总条数（筛选后、分页上限前），供头部「共 N 条 · 显示最近 50 条」显示。
        $expensesTotal = (clone $expenseQuery)->count();
        $expenses = $expenseQuery->orderByDesc('record_date')->orderByDesc('id')->limit(50)->get();
        $consumptions = $conQuery->orderByDesc('record_date')->orderByDesc('id')->limit(50)->get();
        $inventories = Inventory::orderBy('product_name')->get();
        // R1/R2：快捷按钮清单与录入辅助清单，纯视图变量；上方所有查询与汇总口径一字未改。
        $quickItems = $this->quickItems();
        $managedQuickItems = $this->allQuickItems();
        $units = config('ledger_quick_items.units', []);
        $stockFrom = $this->stockFrom;
        $stockTo = $this->stockTo;
        $stockRows = $this->stockRows();
        // v1.7.0 R1/R4：仅在末尾追加只读视图变量；上方所有查询与汇总口径一字未改。
        $stockDetailRows = $this->stockDetailRows();
        $expensePeriod = $this->expensePeriod;
        $expenseBreakdown = $this->categoryBreakdown();
        $creatableCategories = PurchaseRecord::$creatableCategories;

        return view('livewire.ledger.index', compact(
            'income', 'expense', 'profit', 'sales', 'expenses', 'consumptions', 'inventories',
            'receivableTotal', 'receivableOrders', 'quickItems',
            'managedQuickItems', 'units', 'stockFrom', 'stockTo', 'stockRows',
            'stockDetailRows', 'expensePeriod', 'expenseBreakdown', 'creatableCategories',
            'expensesTotal'
        ));
    }
}
