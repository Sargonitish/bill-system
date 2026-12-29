import React, { useCallback, useEffect, useState } from 'react';
import { AlertTriangle, ArrowDownCircle, ArrowUpCircle, Download, SlidersHorizontal } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import { formatCurrency, formatDateTime, formatNumber } from '../../lib/format';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input, Textarea } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';

interface InventoryRow {
  id: number;
  sku: string;
  name: string;
  category_name: string;
  unit: string;
  available_quantity: number;
  min_stock_level: number;
  purchase_cost: number;
  selling_price: number;
  stock_value: number;
  retail_value: number;
  stock_state: 'in_stock' | 'low_stock' | 'out_of_stock';
}

interface StockTx {
  id: number;
  product_name: string;
  sku: string;
  unit: string;
  type: string;
  quantity_change: number;
  quantity_before: number;
  quantity_after: number;
  notes: string;
  user_name: string | null;
  created_at: string;
}

export function InventoryPage() {
  const { notify } = useToast();
  const [tab, setTab] = useState<'stock' | 'alerts' | 'history'>('stock');
  const [items, setItems] = useState<InventoryRow[]>([]);
  const [summary, setSummary] = useState({ total_skus: 0, total_cost_value: 0, total_retail_value: 0 });
  const [history, setHistory] = useState<StockTx[]>([]);
  const [filter, setFilter] = useState('all');
  const [loading, setLoading] = useState(true);

  const [moveModal, setMoveModal] = useState<{ mode: 'stock_in' | 'stock_out' | 'adjust'; item: InventoryRow } | null>(null);
  const [qty, setQty] = useState('');
  const [unitCost, setUnitCost] = useState('');
  const [notes, setNotes] = useState('');
  const [saving, setSaving] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const [invRes, txRes] = await Promise.all([
        api.get<{ items: InventoryRow[]; summary: { total_skus: number; total_cost_value: number; total_retail_value: number } }>(
          `/inventory?filter=${filter}`
        ),
        api.get<StockTx[]>('/inventory/transactions'),
      ]);
      setItems(invRes.items);
      setSummary(invRes.summary);
      setHistory(txRes);
    } finally {
      setLoading(false);
    }
  }, [filter]);

  useEffect(() => {
    void load();
  }, [load]);

  const openMove = (mode: 'stock_in' | 'stock_out' | 'adjust', item: InventoryRow) => {
    setMoveModal({ mode, item });
    setQty(mode === 'adjust' ? String(item.available_quantity) : '');
    setUnitCost(String(item.purchase_cost));
    setNotes('');
  };

  const handleSubmitMove = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!moveModal) return;
    setSaving(true);
    try {
      if (moveModal.mode === 'adjust') {
        await api.post('/inventory/adjust', {
          product_id: moveModal.item.id,
          new_quantity: Number(qty),
          notes: notes || 'Manual physical count adjustment',
        });
      } else {
        const endpoint = moveModal.mode === 'stock_in' ? '/inventory/stock-in' : '/inventory/stock-out';
        await api.post(endpoint, {
          product_id: moveModal.item.id,
          quantity: Number(qty),
          unit_cost: Number(unitCost || moveModal.item.purchase_cost),
          notes,
        });
      }
      notify('Inventory updated.');
      setMoveModal(null);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Stock update failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const alertItems = items.filter((i) => i.stock_state !== 'in_stock');

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl font-bold text-ink">Inventory Management</h1>
          <p className="text-sm text-muted">Track real-time bakery stock, stock-in/out entries, manual audits, and stock valuation.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <a
            href="/api/v1/inventory/report/export?format=csv"
            className="inline-flex min-h-10 items-center gap-2 rounded-md border border-line bg-surface px-3.5 py-2 text-xs font-semibold text-ink hover:bg-subtle"
          >
            <Download className="h-4 w-4" aria-hidden="true" />
            <span>Export CSV</span>
          </a>
          <a
            href="/api/v1/inventory/report/export?format=pdf"
            className="inline-flex min-h-10 items-center gap-2 rounded-md border border-line bg-surface px-3.5 py-2 text-xs font-semibold text-ink hover:bg-subtle"
          >
            <Download className="h-4 w-4" aria-hidden="true" />
            <span>Export PDF</span>
          </a>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <Card className="p-4">
          <div className="text-xs font-medium text-muted">Tracked Products</div>
          <div className="mt-1 text-2xl font-bold tabular-nums text-ink">{summary.total_skus}</div>
        </Card>
        <Card className="p-4">
          <div className="text-xs font-medium text-muted">Stock Valuation (Cost)</div>
          <div className="mt-1 text-2xl font-bold tabular-nums text-ink">{formatCurrency(summary.total_cost_value)}</div>
        </Card>
        <Card className="p-4">
          <div className="text-xs font-medium text-muted">Stock Valuation (Retail)</div>
          <div className="mt-1 text-2xl font-bold tabular-nums text-primary">{formatCurrency(summary.total_retail_value)}</div>
        </Card>
      </div>

      <div className="flex flex-wrap items-center justify-between gap-3">
        <div className="flex gap-2">
          {[
            { id: 'stock', label: 'Current Stock' },
            { id: 'alerts', label: `Alerts (${alertItems.length})` },
            { id: 'history', label: 'Stock History' },
          ].map((t) => (
            <Button
              key={t.id}
              variant={tab === t.id ? 'primary' : 'secondary'}
              size="sm"
              onClick={() => setTab(t.id as 'stock' | 'alerts' | 'history')}
            >
              {t.label}
            </Button>
          ))}
        </div>
        {tab === 'stock' && (
          <div className="w-48">
            <Dropdown
              value={filter}
              onChange={setFilter}
              options={[
                { value: 'all', label: 'All Stock' },
                { value: 'low', label: 'Low Stock Only' },
                { value: 'out', label: 'Out of Stock Only' },
                { value: 'in', label: 'Healthy Stock' },
              ]}
            />
          </div>
        )}
      </div>

      {loading ? (
        <div className="py-12 text-center text-sm text-muted">Loading inventory...</div>
      ) : tab === 'history' ? (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-line bg-canvas text-muted">
                  <th className="px-4 py-3 font-semibold">Date</th>
                  <th className="px-4 py-3 font-semibold">Product</th>
                  <th className="px-4 py-3 font-semibold">Type</th>
                  <th className="px-4 py-3 text-right font-semibold">Change</th>
                  <th className="px-4 py-3 text-right font-semibold">Before / After</th>
                  <th className="px-4 py-3 font-semibold">Notes</th>
                  <th className="px-4 py-3 font-semibold">By</th>
                </tr>
              </thead>
              <tbody>
                {history.map((tx) => (
                  <tr key={tx.id} className="border-b border-line last:border-0">
                    <td className="px-4 py-2.5 text-muted">{formatDateTime(tx.created_at)}</td>
                    <td className="px-4 py-2.5 font-semibold text-ink">{tx.product_name}</td>
                    <td className="px-4 py-2.5">
                      <Badge
                        tone={
                          tx.type === 'stock_in' || tx.type === 'sale_return'
                            ? 'success'
                            : tx.type === 'sale' || tx.type === 'stock_out'
                              ? 'warning'
                              : 'neutral'
                        }
                      >
                        {tx.type.replace('_', ' ')}
                      </Badge>
                    </td>
                    <td className={`px-4 py-2.5 text-right font-bold tabular-nums ${tx.quantity_change >= 0 ? 'text-success-text' : 'text-danger-text'}`}>
                      {tx.quantity_change >= 0 ? '+' : ''}
                      {formatNumber(tx.quantity_change)} {tx.unit}
                    </td>
                    <td className="px-4 py-2.5 text-right tabular-nums text-muted">
                      {formatNumber(tx.quantity_before)} -&gt; {formatNumber(tx.quantity_after)}
                    </td>
                    <td className="px-4 py-2.5 text-muted">{tx.notes || '-'}</td>
                    <td className="px-4 py-2.5 text-muted">{tx.user_name || 'System'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-line bg-canvas text-xs text-muted">
                  <th className="px-4 py-3 font-semibold">Product</th>
                  <th className="px-4 py-3 font-semibold">Category</th>
                  <th className="px-4 py-3 text-right font-semibold">Available</th>
                  <th className="px-4 py-3 text-right font-semibold">Min Level</th>
                  <th className="px-4 py-3 text-right font-semibold">Cost Value</th>
                  <th className="px-4 py-3 text-right font-semibold">Actions</th>
                </tr>
              </thead>
              <tbody>
                {(tab === 'alerts' ? alertItems : items).map((row) => (
                  <tr key={row.id} className="border-b border-line last:border-0">
                    <td className="px-4 py-3">
                      <div className="font-semibold text-ink">{row.name}</div>
                      <div className="text-xs text-muted">{row.sku}</div>
                    </td>
                    <td className="px-4 py-3 text-xs text-muted">{row.category_name}</td>
                    <td className="px-4 py-3 text-right">
                      <Badge tone={row.stock_state === 'out_of_stock' ? 'danger' : row.stock_state === 'low_stock' ? 'warning' : 'success'}>
                        {formatNumber(row.available_quantity)} {row.unit}
                      </Badge>
                    </td>
                    <td className="px-4 py-3 text-right text-xs tabular-nums text-muted">
                      {formatNumber(row.min_stock_level)} {row.unit}
                    </td>
                    <td className="px-4 py-3 text-right text-xs font-semibold tabular-nums text-ink">
                      {formatCurrency(row.stock_value)}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <div className="inline-flex flex-wrap justify-end gap-1.5">
                        <Button variant="secondary" size="sm" onClick={() => openMove('stock_in', row)}>
                          <ArrowUpCircle className="h-3.5 w-3.5 text-success-text" aria-hidden="true" />
                          <span>Stock In</span>
                        </Button>
                        <Button variant="secondary" size="sm" onClick={() => openMove('stock_out', row)}>
                          <ArrowDownCircle className="h-3.5 w-3.5 text-warning-text" aria-hidden="true" />
                          <span>Out</span>
                        </Button>
                        <Button variant="ghost" size="sm" onClick={() => openMove('adjust', row)} title="Adjust stock count">
                          <SlidersHorizontal className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
                {tab === 'alerts' && alertItems.length === 0 && (
                  <tr>
                    <td colSpan={6} className="px-4 py-8 text-center text-sm text-muted">
                      <AlertTriangle className="mx-auto mb-2 h-5 w-5 text-success-text" aria-hidden="true" />
                      No low-stock or out-of-stock alerts right now.
                    </td>
                  </tr>
                )}
              </tbody>
            </table>
          </div>
        </Card>
      )}

      <Modal
        open={Boolean(moveModal)}
        onClose={() => setMoveModal(null)}
        title={
          moveModal
            ? `${moveModal.mode === 'stock_in' ? 'Stock In' : moveModal.mode === 'stock_out' ? 'Stock Out' : 'Manual Adjustment'}: ${moveModal.item.name}`
            : ''
        }
        subtitle={
          moveModal
            ? `Current stock: ${formatNumber(moveModal.item.available_quantity)} ${moveModal.item.unit}`
            : undefined
        }
        size="sm"
        footer={
          <>
            <Button variant="secondary" onClick={() => setMoveModal(null)}>Cancel</Button>
            <Button type="submit" form="inv-move-form" loading={saving}>Save Entry</Button>
          </>
        }
      >
        <form id="inv-move-form" onSubmit={handleSubmitMove} className="space-y-4">
          <Input
            label={moveModal?.mode === 'adjust' ? `New Stock Quantity (${moveModal.item.unit})` : `Quantity (${moveModal?.item.unit})`}
            type="number"
            step="0.001"
            min={moveModal?.mode === 'adjust' ? '0' : '0.001'}
            required
            value={qty}
            onChange={(e) => setQty(e.target.value)}
          />
          {moveModal?.mode === 'stock_in' && (
            <Input
              label="Unit Cost (INR)"
              type="number"
              step="0.01"
              min="0"
              value={unitCost}
              onChange={(e) => setUnitCost(e.target.value)}
            />
          )}
          <Textarea
            label="Reason / Notes"
            required={moveModal?.mode === 'adjust'}
            value={notes}
            onChange={(e) => setNotes(e.target.value)}
            placeholder={moveModal?.mode === 'stock_in' ? 'Morning oven batch or supplier restock' : 'Spoilage, sample tasting, or count check'}
          />
        </form>
      </Modal>
    </div>
  );
}
