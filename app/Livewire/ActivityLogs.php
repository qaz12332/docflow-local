<?php

namespace App\Livewire;

use App\Models\ActivityLog;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Traits\ExportsCsv;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

#[Layout('layouts.app')]
class ActivityLogs extends Component
{
    use WithPagination;
    use ExportsCsv;

    public string $filterUser = '';

    public string $filterAction = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $search = '';

    public function updatingFilterUser(): void
    {
        $this->resetPage();
    }

    public function updatingFilterAction(): void
    {
        $this->resetPage();
    }

    public function updatingDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatingDateTo(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function mount(): void
    {
        abort_unless((bool) auth()->user()?->is_admin, 403);
    }

    /**
     * 导出当前筛选结果（导出动作本身也记入日志）。
     */
    public function exportCsv(): StreamedResponse
    {
        $rows = $this->query()->get();

        $headers = ['时间', '操作者', '动作', '对象类型', '对象', '描述', 'IP'];
        $data = $rows->map(fn (ActivityLog $l) => [
            $l->created_at?->format('Y-m-d H:i:s') ?? '',
            $l->user_name ?? '—',
            $l->action_label,
            $l->subject_type ?? '',
            $l->subject_label ?? '',
            $l->description ?? '',
            $l->ip_address ?? '',
        ])->all();

        ActivityLogger::exported('system', '导出操作日志 CSV（' . $rows->count() . ' 条）');

        return $this->csvResponse('操作日志_' . date('Ymd_His') . '.csv', $headers, $data);
    }

    public function render(): View
    {
        $logs = $this->query()->with('user')->latest('created_at')->paginate(30);

        $users = User::orderBy('name')->get(['id', 'name']);
        $actions = ActivityLog::actionLabels();

        return view('livewire.activity-logs.index', compact('logs', 'users', 'actions'));
    }

    /**
     * 组装筛选查询（列表与导出共用同一套条件）。
     */
    protected function query(): \Illuminate\Database\Eloquent\Builder
    {
        return ActivityLog::query()->filter([
            'user_id' => $this->filterUser !== '' ? (int) $this->filterUser : null,
            'action' => $this->filterAction,
            'date_from' => $this->dateFrom,
            'date_to' => $this->dateTo,
            'search' => $this->search,
        ]);
    }
}
