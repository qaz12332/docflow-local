<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * v2.0.0：产品资料改为多对多（一份资料可挂多个产品）。
     *
     * 本地 v1.9 与现场 v1.7 的 product_files 结构一致（v1.3 建的一对一表），
     * 差别只在现场没有 product_additives 表，因此一套逻辑通吃两种起点：
     *   1) 建中间表 product_file_product（幂等守卫）；
     *   2) 逐行把旧一对一 product_id 迁成 link（insertOrIgnore，幂等）；
     *   3) 先删含 product_id 的复合索引，再删列（SQLite 兼容）。
     *
     * 红线：空 product_id 或指向已删产品的行「跳过建 link 但保留文件本体」，
     * 迁移前后 product_files 行数必须相等；up()/down() 均可重复执行不报错。
     */
    public function up(): void
    {
        // 1) 中间表：hasTable 守卫保证重入/现场部分迁移安全。
        if (! Schema::hasTable('product_file_product')) {
            Schema::create('product_file_product', function (Blueprint $table) {
                $table->id();
                $table->foreignId('file_id')->constrained('product_files');
                $table->foreignId('product_id')->constrained('products');
                $table->timestamps();

                $table->unique(['file_id', 'product_id']); // 同一资料不重复挂同一产品
                $table->index('product_id');               // 详情页按产品取资料走此索引
            });
        }

        // 2) 旧一对一关系迁成 link。hasColumn 守卫让「已迁移库」直接跳过。
        if (Schema::hasTable('product_files') && Schema::hasColumn('product_files', 'product_id')) {
            DB::table('product_files')->orderBy('id')->chunk(100, function ($rows) {
                foreach ($rows as $row) {
                    // 空 product_id：本体保留，不误删现场数据。
                    if (empty($row->product_id)) {
                        continue;
                    }
                    // 产品已不存在（软删/硬删）：跳过建 link，本体保留。
                    if (! DB::table('products')->where('id', $row->product_id)->exists()) {
                        continue;
                    }
                    DB::table('product_file_product')->insertOrIgnore([
                        'file_id'    => $row->id,
                        'product_id' => $row->product_id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            });

            // 3) SQLite 下 product_id 同时参与复合索引与外键，两者都必须先删：
            //    dropColumn 走表重建，残留的 FOREIGN KEY(product_id) 会报
            //    "unknown column product_id in foreign key definition"。
            if (Schema::hasIndex('product_files', ['product_id', 'file_type'])) {
                Schema::table('product_files', function (Blueprint $table) {
                    $table->dropIndex(['product_id', 'file_type']);
                });
            }
            // 现场旧库可能没有该外键，故先探测再删；try/catch 兼容非 SQLite 驱动。
            $hasProductForeign = DB::getDriverName() !== 'sqlite'
                || collect(DB::select("PRAGMA foreign_key_list('product_files')"))
                    ->contains(fn ($fk): bool => $fk->from === 'product_id');
            if ($hasProductForeign) {
                try {
                    Schema::table('product_files', function (Blueprint $table) {
                        $table->dropForeign(['product_id']);
                    });
                } catch (\Throwable $e) {
                    // 旧库无此外键时删除语句会失败，忽略即可，不影响后续删列。
                }
            }
            Schema::table('product_files', function (Blueprint $table) {
                $table->dropColumn('product_id');
            });
        }
    }

    /**
     * 回滚：加回 nullable 列与复合索引 → 按每个 file 的首条 link 回填 → 删中间表。
     * 回填顺序按 link.id 升序确定；无 link 的行保持 null，本体不删。
     */
    public function down(): void
    {
        // 1) 加回列与索引（hasColumn 守卫让连退不重复加列）。
        if (Schema::hasTable('product_files') && ! Schema::hasColumn('product_files', 'product_id')) {
            Schema::table('product_files', function (Blueprint $table) {
                $table->foreignId('product_id')->nullable()->after('id');
                $table->index(['product_id', 'file_type']);
            });

            // 2) 每个资料取第一条 link 回填 product_id；无 link 的行本体保留。
            if (Schema::hasTable('product_file_product')) {
                $seen = [];
                DB::table('product_file_product')->orderBy('id')
                    ->get(['file_id', 'product_id'])
                    ->each(function ($link) use (&$seen) {
                        if (isset($seen[$link->file_id])) {
                            return;
                        }
                        $seen[$link->file_id] = true;
                        DB::table('product_files')->where('id', $link->file_id)
                            ->update(['product_id' => $link->product_id]);
                    });
            }
        }

        // 3) 最后删中间表：回滚后资料本体仍在，零丢失。
        Schema::dropIfExists('product_file_product');
    }
};
