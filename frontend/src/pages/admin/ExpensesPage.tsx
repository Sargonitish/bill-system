import React, { useCallback, useEffect, useState } from 'react';
import { Pencil, Plus, Trash2 } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import { formatCurrency, formatDate } from '../../lib/format';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, ConfirmDialog, EmptyState, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input, Textarea } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';

interface ExpenseCategory {
  id: number;
  name: string;
  description: string;
  total_spent: number;
}

interface ExpenseRow {
  id: number;
  expense_category_id: number;
  category_name: string;
  name: string;
  amount: number;
  expense_date: string;
  description: string;
  created_by_name?: string;
}

export function ExpensesPage() {
  const { notify } = useToast();
  const [categories, setCategories] = useState<ExpenseCategory[]>([]);
  const [expenses, setExpenses] = useState<ExpenseRow[]>([]);
  const [summary, setSummary] = useState({
    total_expenses: 0,
    net_sales_revenue: 0,
    cogs: 0,
    gross_profit: 0,
    estimated_net_profit: 0,
  });
  const [from, setFrom] = useState(new Date(new Date().getFullYear(), new Date().getMonth(), 1).toISOString().slice(0, 10));
  const [to, setTo] = useState(new Date().toISOString().slice(0, 10));
  const [filterCat, setFilterCat] = useState('');
  const [loading, setLoading] = useState(true);

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<ExpenseRow | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<ExpenseRow | null>(null);
  const [saving, setSaving] = useState(false);

  const [name, setName] = useState('');
  const [catId, setCatId] = useState('');
  const [amount, setAmount] = useState('');
  const [date, setDate] = useState(new Date().toISOString().slice(0, 10));
  const [description, setDescription] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const qs = new URLSearchParams();
      if (from) qs.set('from', from);
      if (to) qs.set('to', to);
      if (filterCat) qs.set('category_id', filterCat);
      const [cats, expRes] = await Promise.all([
        api.get<ExpenseCategory[]>('/expense-categories'),
        api.get<{ items: ExpenseRow[]; summary: typeof summary }>(`/expenses?${qs.toString()}`),
      ]);
      setCategories(cats);
      setExpenses(expRes.items);
      setSummary(expRes.summary);
    } finally {
      setLoading(false);
    }
  }, [from, to, filterCat]);

  useEffect(() => {
    void load();
  }, [load]);

  const openCreate = () => {
    setEditing(null);
    setName('');
    setCatId(categories[0] ? String(categories[0].id) : '');
    setAmount('');
    setDate(new Date().toISOString().slice(0, 10));
    setDescription('');
    setModalOpen(true);
  };

  const openEdit = (row: ExpenseRow) => {
    setEditing(row);
    setName(row.name);
    setCatId(String(row.expense_category_id));
    setAmount(String(row.amount));
    setDate(row.expense_date);
    setDescription(row.description || '');
    setModalOpen(true);
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const payload = {
        name,
        expense_category_id: Number(catId),
        amount: Number(amount),
        expense_date: date,
        description,
      };
      if (editing) {
        await api.put(`/expenses/${editing.id}`, payload);
        notify('Expense updated.');
      } else {
        await api.post('/expenses', payload);
        notify('Expense recorded.');
      }
      setModalOpen(false);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Save failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const handleDelete = async () => {
    if (!deleteTarget) return;
    setSaving(true);
    try {
      await api.del(`/expenses/${deleteTarget.id}`);
      notify('Expense removed.');
      setDeleteTarget(null);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Delete failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl font-bold text-ink">Expense Management</h1>
          <p className="text-sm text-muted">Track raw materials, rent, salaries, electricity, packaging, and net profit impact.</p>
        </div>
        <Button onClick={openCreate}>
          <Plus className="h-4 w-4" aria-hidden="true" />
          <span>Add Expense</span>
        </Button>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <Card className="p-4">
          <div className="text-xs font-medium text-muted">Period Net Sales</div>
          <div className="mt-1 text-xl font-bold tabular-nums text-ink">{formatCurrency(summary.net_sales_revenue)}</div>
        </Card>
        <Card className="p-4">
          <div className="text-xs font-medium text-muted">Gross Profit (Sales - Cost)</div>
          <div className="mt-1 text-xl font-bold tabular-nums text-ink">{formatCurrency(summary.gross_profit)}</div>
        </Card>
        <Card className="p-4">
          <div className="text-xs font-medium text-muted">Total Operating Expenses</div>
          <div className="mt-1 text-xl font-bold tabular-nums text-danger-text">{formatCurrency(summary.total_expenses)}</div>
        </Card>
        <Card className="p-4">
          <div className="text-xs font-medium text-muted">Estimated Net Profit</div>
          <div className={`mt-1 text-xl font-bold tabular-nums ${summary.estimated_net_profit >= 0 ? 'text-success-text' : 'text-danger-text'}`}>
            {formatCurrency(summary.estimated_net_profit)}
          </div>
        </Card>
      </div>

      <Card className="p-4">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <Input label="From Date" type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
          <Input label="To Date" type="date" value={to} onChange={(e) => setTo(e.target.value)} />
          <Dropdown
            label="Category"
            value={filterCat}
            onChange={setFilterCat}
            options={[
              { value: '', label: 'All Categories' },
              ...categories.map((c) => ({ value: String(c.id), label: c.name })),
            ]}
          />
        </div>
      </Card>

      {loading ? (
        <div className="py-12 text-center text-sm text-muted">Loading expenses...</div>
      ) : expenses.length === 0 ? (
        <EmptyState title="No expenses recorded in this period" description="Add a bakery operating expense to track net profit." />
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-line bg-canvas text-xs text-muted">
                  <th className="px-4 py-3 font-semibold">Date</th>
                  <th className="px-4 py-3 font-semibold">Expense Name</th>
                  <th className="px-4 py-3 font-semibold">Category</th>
                  <th className="px-4 py-3 text-right font-semibold">Amount</th>
                  <th className="px-4 py-3 text-right font-semibold">Actions</th>
                </tr>
              </thead>
              <tbody>
                {expenses.map((row) => (
                  <tr key={row.id} className="border-b border-line last:border-0">
                    <td className="px-4 py-3 text-xs text-muted">{formatDate(row.expense_date)}</td>
                    <td className="px-4 py-3">
                      <div className="font-semibold text-ink">{row.name}</div>
                      {row.description && <div className="text-xs text-muted">{row.description}</div>}
                    </td>
                    <td className="px-4 py-3">
                      <Badge tone="neutral">{row.category_name}</Badge>
                    </td>
                    <td className="px-4 py-3 text-right font-semibold tabular-nums text-ink">
                      {formatCurrency(row.amount)}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <div className="inline-flex gap-1.5">
                        <Button variant="secondary" size="sm" onClick={() => openEdit(row)}>
                          <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                        <Button variant="ghost" size="sm" onClick={() => setDeleteTarget(row)} aria-label={`Delete ${row.name}`}>
                          <Trash2 className="h-3.5 w-3.5 text-danger-text" aria-hidden="true" />
                        </Button>
                      </div>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      )}

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? 'Edit Expense' : 'Record Bakery Expense'}
        footer={
          <>
            <Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button>
            <Button type="submit" form="exp-form" loading={saving}>Save Expense</Button>
          </>
        }
      >
        <form id="exp-form" onSubmit={handleSave} className="space-y-4">
          <Input label="Expense Name" required value={name} onChange={(e) => setName(e.target.value)} placeholder="e.g., Flour sacks order" />
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Dropdown
              label="Category"
              value={catId}
              onChange={setCatId}
              options={categories.map((c) => ({ value: String(c.id), label: c.name }))}
            />
            <Input label="Amount (INR)" type="number" step="0.01" min="0.01" required value={amount} onChange={(e) => setAmount(e.target.value)} />
          </div>
          <Input label="Date" type="date" required value={date} onChange={(e) => setDate(e.target.value)} />
          <Textarea label="Description" value={description} onChange={(e) => setDescription(e.target.value)} />
        </form>
      </Modal>

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        onClose={() => setDeleteTarget(null)}
        onConfirm={handleDelete}
        title="Remove Expense"
        message={`Remove "${deleteTarget?.name}" (${formatCurrency(deleteTarget?.amount)})?`}
        confirmLabel="Remove"
        destructive
        loading={saving}
      />
    </div>
  );
}
