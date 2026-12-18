import './bootstrap';

/**
 * v5.3.0：手机首页「库存速览」拖动排序。
 *
 * 仅当页面存在 [data-stock-list] 时生效；事件委托挂在 document 上，
 * Livewire 重渲染列表后无需重新绑定。松手后把当前行的 data-stock-id 顺序
 * 交给 Livewire 组件 updateStockOrder() 落库（inventories.sort_order）。
 */
document.addEventListener('pointerdown', (event) => {
    const handle = event.target instanceof Element ? event.target.closest('[data-stock-drag-handle]') : null;
    if (!handle) return;

    const row = handle.closest('[data-stock-row]');
    const list = row ? row.closest('[data-stock-list]') : null;
    if (!row || !list) return;

    event.preventDefault();

    const drag = { row, list, pointerId: event.pointerId };
    row.classList.add('stock-row-dragging');

    try {
        handle.setPointerCapture(event.pointerId);
    } catch (error) {
        // 老浏览器不支持 pointer capture：退回普通冒泡事件，不影响排序逻辑
    }

    const onMove = (moveEvent) => {
        if (moveEvent.pointerId !== drag.pointerId) return;
        moveEvent.preventDefault();

        const y = moveEvent.clientY;
        const siblings = Array.from(list.querySelectorAll('[data-stock-row]'))
            .filter((el) => el !== drag.row);

        let next = null;
        for (const sibling of siblings) {
            const rect = sibling.getBoundingClientRect();
            if (y < rect.top + rect.height / 2) {
                next = sibling;
                break;
            }
        }

        if (next) {
            if (drag.row.nextElementSibling !== next) list.insertBefore(drag.row, next);
        } else if (list.lastElementChild !== drag.row) {
            list.appendChild(drag.row);
        }
    };

    const finish = (endEvent) => {
        if (endEvent.pointerId !== drag.pointerId) return;

        document.removeEventListener('pointermove', onMove);
        document.removeEventListener('pointerup', finish);
        document.removeEventListener('pointercancel', finish);
        drag.row.classList.remove('stock-row-dragging');

        const ids = Array.from(list.querySelectorAll('[data-stock-row]'))
            .map((el) => el.getAttribute('data-stock-id'))
            .filter(Boolean);

        const root = list.closest('[wire\\:id]');
        const wireId = root ? root.getAttribute('wire:id') : null;
        const component = wireId && window.Livewire ? window.Livewire.find(wireId) : null;

        if (component && ids.length) {
            component.updateStockOrder(ids);
        }
    };

    document.addEventListener('pointermove', onMove, { passive: false });
    document.addEventListener('pointerup', finish);
    document.addEventListener('pointercancel', finish);
});
