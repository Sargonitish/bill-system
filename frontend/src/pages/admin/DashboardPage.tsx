import React, { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  AlertTriangle,
  ArrowRight,
  IndianRupee,
  Package,
  Receipt,
  ShoppingCart,
  TrendingUp,
  Wallet,
} from 'lucide-react';
import { api } from '../../lib/api';
import { formatCurrency, formatDateTime, formatNumber } from '../../lib/format';
import { Badge, Card } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { AreaTrendChart, BarBreakdownChart } from '../../components/charts/Charts';

interface OverviewResponse {
  kpis: {
    today_sales: number;
    today_bills: number;
    monthly_sales: number;
    monthly_bills: number;
    total_products: number;
    low_stock_count: number;
    out_of_stock_count: number;
    monthly_expenses: number;
    total_expenses: number;
    gross_profit: number;
    estimated_profit: number;
    unread_messages: number;
  };
  low_stock_items: Array<{
    id: number;
    sku: string;
    name: string;
    unit: string;
    min_stock_level: number;
    available_quantity: number;
    category_name: string;
  }>;
  recent_transactions: Array<{
    id: number;
    invoice_number: string;
    customer_name: string;
    grand_total: number;
    payment_method: string;
    status: string;
    created_at: string;
    cashier_name: string;
  }>;
  best_selling_products: Array<{
    product_id: number;
    name: string;
    unit: string;
    qty_sold: number;
    revenue: number;
  }>;
  charts: {
    sales_trend: Array<{ date: string; label: string; sales: number; bills: number }>;
    payment_split: Array<{ method: string; total: number; bills: number }>;
    category_split: Array<{ category: string; total: number }>;
  };
}

export function DashboardPage() {
  const [data, setData] = useState<OverviewResponse | null>(null);
  const [loading, setLoading] = useState(true);

  useEffect(() => {
    api
      .get<OverviewResponse>('/dashboard/overview')
      .then(setData)
      .finally(() => setLoading(false));
  }, []);

  if (loading || !data) {
    return <div className="py-12 text-center text-sm text-muted">Loading bakery dashboard...</div>;
  }

  const { kpis } = data;

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl font-bold text-ink sm:text-3xl">Bakery Operations Overview</h1>
          <p className="mt-1 text-sm text-muted">
            Live daily billing, stock health, expenses, and estimated shop profitability.
          </p>
        </div>
        <div className="flex flex-wrap gap-2">
          <Link to="/admin/pos">
            <Button>
              <ShoppingCart className="h-4 w-4" aria-hidden="true" />
              <span>Open POS Billing</span>
            </Button>
          </Link>
          <Link to="/admin/reports">
            <Button variant="secondary">
              <span>Full Reports</span>
              <ArrowRight className="h-4 w-4" aria-hidden="true" />
            </Button>
          </Link>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-4 lg:grid-cols-12">
        <div className="rounded-xl border border-line bg-[var(--bg-inverse)] p-5 text-[var(--text-inverse)] lg:col-span-5">
          <div className="flex items-center justify-between">
            <span className="text-xs font-semibold uppercase tracking-wider text-[var(--text-inverse-muted)]">
              Today&apos;s Total Sales
            </span>
            <IndianRupee className="h-4 w-4 text-[var(--text-inverse-muted)]" aria-hidden="true" />
          </div>
          <div className="mt-2 font-display text-3xl font-bold tabular-nums sm:text-4xl">
            {formatCurrency(kpis.today_sales)}
          </div>
          <div className="mt-3 flex flex-wrap gap-4 border-t border-white/15 pt-3 text-xs text-[var(--text-inverse-muted)]">
            <span>Today&apos;s Bills: <strong className="text-[var(--text-inverse)] tabular-nums">{kpis.today_bills}</strong></span>
            <span>Monthly Sales: <strong className="text-[var(--text-inverse)] tabular-nums">{formatCurrency(kpis.monthly_sales)}</strong></span>
          </div>
        </div>

        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:col-span-7">
          <Card className="p-4">
            <div className="flex items-center justify-between text-xs font-medium text-muted">
              <span>Monthly Sales</span>
              <Receipt className="h-4 w-4 text-primary" aria-hidden="true" />
            </div>
            <div className="mt-2 text-lg font-bold tabular-nums text-ink">{formatCurrency(kpis.monthly_sales)}</div>
            <div className="mt-1 text-xs text-muted">{kpis.monthly_bills} bills</div>
          </Card>

          <Card className="p-4">
            <div className="flex items-center justify-between text-xs font-medium text-muted">
              <span>Monthly Expenses</span>
              <Wallet className="h-4 w-4 text-primary" aria-hidden="true" />
            </div>
            <div className="mt-2 text-lg font-bold tabular-nums text-ink">{formatCurrency(kpis.monthly_expenses)}</div>
            <div className="mt-1 text-xs text-muted">Total: {formatCurrency(kpis.total_expenses)}</div>
          </Card>

          <Card className="p-4">
            <div className="flex items-center justify-between text-xs font-medium text-muted">
              <span>Estimated Profit</span>
              <TrendingUp className="h-4 w-4 text-primary" aria-hidden="true" />
            </div>
            <div className={`mt-2 text-lg font-bold tabular-nums ${kpis.estimated_profit >= 0 ? 'text-success-text' : 'text-danger-text'}`}>
              {formatCurrency(kpis.estimated_profit)}
            </div>
            <div className="mt-1 text-xs text-muted">Gross: {formatCurrency(kpis.gross_profit)}</div>
          </Card>

          <Card className="p-4">
            <div className="flex items-center justify-between text-xs font-medium text-muted">
              <span>Catalog &amp; Stock</span>
              <Package className="h-4 w-4 text-primary" aria-hidden="true" />
            </div>
            <div className="mt-2 text-lg font-bold tabular-nums text-ink">{kpis.total_products} items</div>
            <div className="mt-1 text-xs text-muted">
              {kpis.low_stock_count} low, {kpis.out_of_stock_count} out
            </div>
          </Card>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <Card className="p-5 lg:col-span-8">
          <div className="mb-3">
            <h2 className="text-base font-semibold text-ink">14-Day Sales Trend</h2>
            <p className="text-xs text-muted">Completed invoice totals per day</p>
          </div>
          <AreaTrendChart data={data.charts.sales_trend} />
        </Card>

        <Card className="p-5 lg:col-span-4">
          <h2 className="text-base font-semibold text-ink">Sales by Category</h2>
          <p className="mb-4 text-xs text-muted">Current month revenue distribution</p>
          <BarBreakdownChart
            data={data.charts.category_split.map((c) => ({ label: c.category, value: Number(c.total) }))}
          />
          <div className="mt-5 border-t border-line pt-4">
            <h3 className="mb-2 text-xs font-semibold uppercase tracking-wide text-muted">Payment Split</h3>
            <div className="flex flex-wrap gap-2">
              {data.charts.payment_split.map((p) => (
                <Badge key={p.method} tone="neutral">
                  {p.method.toUpperCase()}: {formatCurrency(p.total)}
                </Badge>
              ))}
            </div>
          </div>
        </Card>
      </div>

      <div className="grid grid-cols-1 gap-6 lg:grid-cols-12">
        <Card className="p-5 lg:col-span-7">
          <div className="mb-4 flex items-center justify-between">
            <h2 className="text-base font-semibold text-ink">Recent Transactions</h2>
            <Link to="/admin/invoices" className="text-xs font-semibold text-primary hover:underline">
              View All Invoices
            </Link>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-line text-muted">
                  <th className="pb-2 font-semibold">Invoice</th>
                  <th className="pb-2 font-semibold">Customer</th>
                  <th className="pb-2 font-semibold">Payment</th>
                  <th className="pb-2 text-right font-semibold">Amount</th>
                  <th className="pb-2 text-right font-semibold">Status</th>
                </tr>
              </thead>
              <tbody>
                {data.recent_transactions.map((tx) => (
                  <tr key={tx.id} className="border-b border-line last:border-0">
                    <td className="py-2.5 font-semibold text-ink">
                      <div>{tx.invoice_number}</div>
                      <div className="text-[11px] font-normal text-muted">{formatDateTime(tx.created_at)}</div>
                    </td>
                    <td className="py-2.5 text-ink">{tx.customer_name}</td>
                    <td className="py-2.5 uppercase text-muted">{tx.payment_method}</td>
                    <td className="py-2.5 text-right font-semibold tabular-nums text-ink">
                      {formatCurrency(tx.grand_total)}
                    </td>
                    <td className="py-2.5 text-right">
                      <Badge tone={tx.status === 'completed' ? 'success' : 'danger'}>{tx.status}</Badge>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>

        <div className="space-y-6 lg:col-span-5">
          <Card className="p-5">
            <h2 className="mb-3 text-base font-semibold text-ink">Best-Selling Products (30 Days)</h2>
            <div className="space-y-2.5">
              {data.best_selling_products.map((item) => (
                <div key={item.product_id} className="flex items-center justify-between border-b border-line pb-2 last:border-0 last:pb-0">
                  <div>
                    <div className="text-sm font-medium text-ink">{item.name}</div>
                    <div className="text-xs text-muted">
                      {formatNumber(item.qty_sold)} {item.unit} sold
                    </div>
                  </div>
                  <div className="text-sm font-semibold tabular-nums text-ink">
                    {formatCurrency(item.revenue)}
                  </div>
                </div>
              ))}
            </div>
          </Card>

          <Card className="p-5">
            <div className="mb-3 flex items-center justify-between">
              <div className="flex items-center gap-2">
                <AlertTriangle className="h-4 w-4 text-warning-text" aria-hidden="true" />
                <h2 className="text-base font-semibold text-ink">Low &amp; Out-of-Stock Alerts</h2>
              </div>
              <Link to="/admin/inventory" className="text-xs font-semibold text-primary hover:underline">
                Restock
              </Link>
            </div>
            {data.low_stock_items.length === 0 ? (
              <p className="text-xs text-muted">All products are above their minimum stock thresholds.</p>
            ) : (
              <div className="space-y-2">
                {data.low_stock_items.map((item) => (
                  <div key={item.id} className="flex items-center justify-between rounded-lg border border-line bg-canvas px-3 py-2 text-xs">
                    <div>
                      <div className="font-semibold text-ink">{item.name}</div>
                      <div className="text-muted">Min level: {formatNumber(item.min_stock_level)} {item.unit}</div>
                    </div>
                    <Badge tone={item.available_quantity <= 0 ? 'danger' : 'warning'}>
                      {item.available_quantity <= 0
                        ? 'Out of Stock'
                        : `${formatNumber(item.available_quantity)} ${item.unit}`}
                    </Badge>
                  </div>
                ))}
              </div>
            )}
          </Card>
        </div>
      </div>
    </div>
  );
}
