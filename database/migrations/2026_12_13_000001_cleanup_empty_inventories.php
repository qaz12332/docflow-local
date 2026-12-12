<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * v2.7.0 R3：一次性清理「qty<=0 或 qty IS NULL 且无任何进货/领料记录引用」的库存空行。
 *
 * 背景：删除化学品入库会把库存 qty 减到 0，但旧版本保留库存行本身，
 * 进出存只读合成于是永远显示这个品名（死数据）。本迁移幂等清掉历史空行；
 * 运行时删除由 Ledger::deleteExpense() 的安全闸门负责。
 *
 * 安全边界（客户数据重于一切）：
 * - 品名比对用 trim + mb_strtolower 归一，与 Ledger::normName() 完全一致；
 * - 只要 purchase_records / consumption_records 中任一记录引用该品名，一律保留；
 * - 引用表不齐时无法证明「无引用」，整批跳过，一行都不删；
 * - 被删行先写入 cleanup_empty_inventories_backup（含完整 JSON 快照），down() 可还原；
 * - 重跑 up() 幂等：已清理的行不会重复备份，有引用的空行反复检查仍保留。
 *
 * 兼容性：inventories / purchase_records 自 v1.7 之前就存在，
 * consumption_records 自 v1.7 起存在；v1.7 现场升级上来可安全执行。
 */
return new class extends Migration
{
    /** 被清理行的备份表：让 down() 有机会恢复，避免不可逆的数据丢失。 */
    private const BACKUP_TABLE = 'cleanup_empty_inventories_backup';

    /**
     * 清理无引用空行；无可清理数据或引用表不齐时安全 no-op。
     */
    public function up(): void
    {
        // 引用表不齐 → 无法证明无引用 → 保守跳过（包括备份表都不建）。
        if (! Schema::hasTable('inventories')
            || ! Schema::hasTable('purchase_records')
            || ! Schema::hasTable('consumption_records')) {
            return;
        }

        if (! Schema::hasTable(self::BACKUP_TABLE)) {
            Schema::create(self::BACKUP_TABLE, function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('inventory_id')->index();
                $table->string('product_name');
                $table->text('payload'); // 被删库存行的完整 JSON 快照
                $table->timestamp('deleted_at');
            });
        }

        // 与 Ledger::normName() 逐字一致：trim + 大小写归一。
        $norm = static function ($name): string {
            return trim(mb_strtolower((string) $name));
        };

        // 一次性收集全部被引用的归一品名，避免逐行重复查库。
        $referenced = [];
        foreach (['purchase_records', 'consumption_records'] as $table) {
            foreach (DB::table($table)->whereNotNull('product_name')->pluck('product_name') as $name) {
                $referenced[$norm($name)] = true;
            }
        }

        foreach (DB::table('inventories')->orderBy('id')->get() as $row) {
            $qty = $row->qty;
            if ($qty !== null && (float) $qty > 0) {
                continue; // qty>0 的正常库存行一律不碰
            }

            $key = $norm($row->product_name);
            if ($key === '' || isset($referenced[$key])) {
                continue; // 空品名 / 仍有历史记录引用 → 保守保留
            }

            // 幂等：历史上已备份过的同一 id 不重复写备份，只补删可能残留的行。
            if (! DB::table(self::BACKUP_TABLE)->where('inventory_id', $row->id)->exists()) {
                DB::table(self::BACKUP_TABLE)->insert([
                    'inventory_id' => (int) $row->id,
                    'product_name' => (string) $row->product_name,
                    'payload' => json_encode((array) $row, JSON_UNESCAPED_UNICODE),
                    'deleted_at' => now(),
                ]);
            }
            DB::table('inventories')->where('id', $row->id)->delete();
        }
    }

    /**
     * 尽力还原被清理的库存行（同品名已有新行时用 insertOrIgnore 跳过，绝不影响新数据），
     * 随后移除备份表。若现场已产生新的业务数据，请勿执行回滚。
     */
    public function down(): void
    {
        if (! Schema::hasTable(self::BACKUP_TABLE)) {
            return;
        }

        if (Schema::hasTable('inventories')) {
            foreach (DB::table(self::BACKUP_TABLE)->orderBy('id')->get() as $backup) {
                $payload = json_decode((string) $backup->payload, true);
                if (! is_array($payload)) {
                    continue;
                }

                DB::table('inventories')->insertOrIgnore([
                    'id' => (int) ($payload['id'] ?? $backup->inventory_id),
                    'product_name' => (string) ($payload['product_name'] ?? $backup->product_name),
                    'qty' => $payload['qty'] ?? 0,
                    'unit' => $payload['unit'] ?? null,
                    'last_updated' => $payload['last_updated'] ?? null,
                    'remark' => $payload['remark'] ?? null,
                    'created_at' => $payload['created_at'] ?? now(),
                    'updated_at' => $payload['updated_at'] ?? now(),
                ]);
            }
        }

        Schema::dropIfExists(self::BACKUP_TABLE);
    }
};
