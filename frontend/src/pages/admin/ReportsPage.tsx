import React, { useCallback, useEffect, useState } from 'react';
import { Download } from 'lucide-react';
import { api } from '../../lib/api';
import { formatCurrency, formatNumber } from '../../lib/format';
import { Card } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';
import { AreaTrendChart, BarBreakdownChart } from '../../components/charts/Charts';

type ReportTab = 'sales' | 'products' | 'categories' | 'payments' | 'discounts' | 'expenses' | 'profit';

export function ReportsPage() {
  const [tab, setTab] = useState<ReportTab>('sales');
  const [period, setPeriod] = useState<'daily' | 'weekly' | 'monthly' | 'yearly'>('daily');
  const [from, setFrom] = useState(new Date(Date.now() - 29 * 86400000).toISOString().slice(0, 10));
  const [to, setTo] = useState(new Date().toISOString().slice(0, 10));
  const [data, setData] = useState<Record<string, unknown> | null>(null);
  const [loading, setLoading] = useState(true);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const qs = new URLSearchParams({ from, to });
      if (tab === 'sales') qs.set('period', period);
      const res = await api.get<Record<string, unknown>>(`/reports/${tab}?${qs.toString()}`);
      setData(res);
    } finally {
      setLoading(false);
    }
  }, [tab, period, from, to]);

  useEffect(() => {
    void load();
  }, [load]);

  const exportUrl = (format: 'csv' | 'pdf') =>
    `/api/v1/reports/export?type=${tab}&format=${format}&period=${period}&from=${from}&to=${to}`;

  const rows = (data?.rows as Array<Record<string, unknown>>) || [];

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl font-bold text-ink">Sales &amp; Financial Reports</h1>
          <p className="text-sm text-muted">Filter by date range across all sales, product, payment, discount, expense, and profit views.</p>
        </div>
        <div className="flex flex-wrap gap-2">
          <a
            href={exportUrl('csv')}
            className="inline-flex min-h-10 items-center gap-2 rounded-md border border-line bg-surface px-3.5 py-2 text-xs font-semibold text-ink hover:bg-subtle"
          >
            <Download className="h-4 w-4" aria-hidden="true" />
            <span>Export CSV</span>
          </a>
          <a
            href={exportUrl('pdf')}
            className="inline-flex min-h-10 items-center gap-2 rounded-md bg-primary px-3.5 py-2 text-xs font-semibold text-[var(--action-primary-text)] hover:bg-primary-hover"
          >
            <Download className="h-4 w-4" aria-hidden="true" />
            <span>Export PDF</span>
          </a>
        </div>
      </div>

      <div className="flex flex-wrap gap-2">
        {(
          [
            ['sales', 'Sales (Day/Week/Month/Year)'],
            ['products', 'Product-wise'],
            ['categories', 'Category-wise'],
            ['payments', 'Payment Methods'],
            ['discounts', 'Discounts'],
            ['expenses', 'Expenses'],
            ['profit', 'Profit Estimate'],
          ] as Array<[ReportTab, string]>
        ).map(([id, label]) => (
          <Button key={id} variant={tab === id ? 'primary' : 'secondary'} size="sm" onClick={() => setTab(id)}>
            {label}
          </Button>
        ))}
      </div>

      <Card className="p-4">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <Input label="From Date" type="date" value={from} onChange={(e) => setFrom(e.target.value)} />
          <Input label="To Date" type="date" value={to} onChange={(e) => setTo(e.target.value)} />
          {tab === 'sales' && (
            <Dropdown
              label="Grouping Period"
              value={period}
              onChange={(v) => setPeriod(v as 'daily' | 'weekly' | 'monthly' | 'yearly')}
              options={[
                { value: 'daily', label: 'Daily Sales' },
                { value: 'weekly', label: 'Weekly Sales' },
                { value: 'monthly', label: 'Monthly Sales' },
                { value: 'yearly', label: 'Yearly Sales' },
              ]}
            />
          )}
        </div>
      </Card>

      {loading || !data ? (
        <div className="py-12 text-center text-sm text-muted">Generating report...</div>
      ) : tab === 'profit' ? (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
          {[
            ['Completed Bills', String(data.bills)],
            ['Gross Sales', formatCurrency(data.gross_sales as number)],
            ['Discounts Given', formatCurrency(data.discounts as number)],
            ['Taxes Collected', formatCurrency(data.taxes as number)],
            ['Net Revenue (Excl. Tax)', formatCurrency(data.net_revenue as number)],
            ['Cost of Goods Sold', formatCurrency(data.cogs as number)],
            ['Gross Profit', formatCurrency(data.gross_profit as number)],
            ['Operating Expenses', formatCurrency(data.expenses as number)],
          ].map(([label, value]) => (
            <Card key={label} className="p-4">
              <div className="text-xs font-medium text-muted">{label}</div>
              <div className="mt-1 text-xl font-bold tabular-nums text-ink">{value}</div>
            </Card>
          ))}
          <div className="rounded-xl border border-line bg-[var(--bg-inverse)] p-5 text-[var(--text-inverse)] sm:col-span-2 lg:col-span-4">
            <div className="flex flex-wrap items-center justify-between gap-4">
              <div>
                <div className="text-xs uppercase tracking-wider text-[var(--text-inverse-muted)]">Estimated Net Profit</div>
                <div className="mt-1 font-display text-3xl font-bold tabular-nums">
                  {formatCurrency(data.estimated_net_profit as number)}
                </div>
              </div>
              <div className="text-right">
                <div className="text-xs text-[var(--text-inverse-muted)]">Estimated Net Margin</div>
                <div className="text-2xl font-bold tabular-nums">{String(data.net_margin_percent)}%</div>
              </div>
            </div>
          </div>
        </div>
      ) : (
        <div className="space-y-6">
          {tab === 'sales' && (
            <Card className="p-5">
              <AreaTrendChart
                title="Sales Report Chart"
                data={rows.map((r) => ({
                  label: String(r.label),
                  sales: Number(r.total_sales || 0),
                }))}
              />
            </Card>
          )}
          {(tab === 'categories' || tab === 'payments') && (
            <Card className="p-5">
              <BarBreakdownChart
                data={rows.map((r) => ({
                  label: String(r.category_name || String(r.method || '').toUpperCase()),
                  value: Number(r.revenue ?? r.total_amount ?? 0),
                }))}
              />
            </Card>
          )}

          <Card className="overflow-hidden">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead>
                  <tr className="border-b border-line bg-canvas text-xs text-muted">
                    {tab === 'sales' && (
                      <>
                        <th className="px-4 py-3 font-semibold">Period</th>
                        <th className="px-4 py-3 text-right font-semibold">Bills</th>
                        <th className="px-4 py-3 text-right font-semibold">Subtotal</th>
                        <th className="px-4 py-3 text-right font-semibold">Discounts</th>
                        <th className="px-4 py-3 text-right font-semibold">Taxes</th>
                        <th className="px-4 py-3 text-right font-semibold">Total Sales</th>
                      </>
                    )}
                    {tab === 'products' && (
                      <>
                        <th className="px-4 py-3 font-semibold">Product</th>
                        <th className="px-4 py-3 text-right font-semibold">Qty Sold</th>
                        <th className="px-4 py-3 text-right font-semibold">Revenue</th>
                        <th className="px-4 py-3 text-right font-semibold">Cost</th>
                        <th className="px-4 py-3 text-right font-semibold">Gross Profit</th>
                      </>
                    )}
                    {tab === 'categories' && (
                      <>
                        <th className="px-4 py-3 font-semibold">Category</th>
                        <th className="px-4 py-3 text-right font-semibold">Units Sold</th>
                        <th className="px-4 py-3 text-right font-semibold">Revenue</th>
                        <th className="px-4 py-3 text-right font-semibold">Gross Profit</th>
                      </>
                    )}
                    {tab === 'payments' && (
                      <>
                        <th className="px-4 py-3 font-semibold">Payment Method</th>
                        <th className="px-4 py-3 text-right font-semibold">Bills</th>
                        <th className="px-4 py-3 text-right font-semibold">Total Collected</th>
                      </>
                    )}
                    {tab === 'discounts' && (
                      <>
                        <th className="px-4 py-3 font-semibold">Invoice</th>
                        <th className="px-4 py-3 font-semibold">Customer</th>
                        <th className="px-4 py-3 text-right font-semibold">Subtotal</th>
                        <th className="px-4 py-3 text-right font-semibold">Discount</th>
                        <th className="px-4 py-3 text-right font-semibold">Grand Total</th>
                      </>
                    )}
                    {tab === 'expenses' && (
                      <>
                        <th className="px-4 py-3 font-semibold">Date</th>
                        <th className="px-4 py-3 font-semibold">Category</th>
                        <th className="px-4 py-3 font-semibold">Expense</th>
                        <th className="px-4 py-3 text-right font-semibold">Amount</th>
                      </>
                    )}
                  </tr>
                </thead>
                <tbody>
                  {rows.length === 0 ? (
                    <tr>
                      <td colSpan={6} className="px-4 py-8 text-center text-sm text-muted">
                        No records found for this date range.
                      </td>
                    </tr>
                  ) : (
                    rows.map((r, idx) => (
                      <tr key={idx} className="border-b border-line last:border-0">
                        {tab === 'sales' && (
                          <>
                            <td className="px-4 py-2.5 font-semibold text-ink">{String(r.label)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{String(r.bills)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{formatCurrency(r.subtotal as number)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{formatCurrency(r.discounts as number)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{formatCurrency(r.taxes as number)}</td>
                            <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-ink">{formatCurrency(r.total_sales as number)}</td>
                          </>
                        )}
                        {tab === 'products' && (
                          <>
                            <td className="px-4 py-2.5 font-semibold text-ink">{String(r.product_name)} <span className="text-xs font-normal text-muted">({String(r.sku)})</span></td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{formatNumber(r.quantity_sold as number)} {String(r.unit)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{formatCurrency(r.revenue as number)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums text-muted">{formatCurrency(r.cost_total as number)}</td>
                            <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-success-text">{formatCurrency(r.gross_profit as number)}</td>
                          </>
                        )}
                        {tab === 'categories' && (
                          <>
                            <td className="px-4 py-2.5 font-semibold text-ink">{String(r.category_name)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{formatNumber(r.quantity_sold as number)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{formatCurrency(r.revenue as number)}</td>
                            <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-success-text">{formatCurrency(r.gross_profit as number)}</td>
                          </>
                        )}
                        {tab === 'payments' && (
                          <>
                            <td className="px-4 py-2.5 font-semibold uppercase text-ink">{String(r.method)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{String(r.bills)}</td>
                            <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-ink">{formatCurrency(r.total_amount as number)}</td>
                          </>
                        )}
                        {tab === 'discounts' && (
                          <>
                            <td className="px-4 py-2.5 font-semibold text-ink">{String(r.invoice_number)}</td>
                            <td className="px-4 py-2.5 text-muted">{String(r.customer_name)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{formatCurrency(r.subtotal as number)}</td>
                            <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-danger-text">{formatCurrency(r.discount_amount as number)}</td>
                            <td className="px-4 py-2.5 text-right tabular-nums">{formatCurrency(r.grand_total as number)}</td>
                          </>
                        )}
                        {tab === 'expenses' && (
                          <>
                            <td className="px-4 py-2.5 text-xs text-muted">{String(r.expense_date)}</td>
                            <td className="px-4 py-2.5 text-xs text-muted">{String(r.category_name)}</td>
                            <td className="px-4 py-2.5 font-semibold text-ink">{String(r.name)}</td>
                            <td className="px-4 py-2.5 text-right font-semibold tabular-nums text-ink">{formatCurrency(r.amount as number)}</td>
                          </>
                        )}
                      </tr>
                    ))
                  )}
                </tbody>
              </table>
            </div>
          </Card>
        </div>
      )}
    </div>
  );
}
