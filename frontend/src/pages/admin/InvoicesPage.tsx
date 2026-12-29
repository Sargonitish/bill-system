import React, { useCallback, useEffect, useState } from 'react';
import { Ban, Download, Eye, Printer, Search } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import type { BusinessSettings, Invoice } from '../../lib/types';
import { formatCurrency, formatDateTime } from '../../lib/format';
import { useAuth } from '../../context/AuthContext';
import { useSiteConfig } from '../../context/SiteConfigContext';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, EmptyState, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Textarea } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';
import {
  PrintableInvoiceA4,
  PrintableReceipt80mm,
  triggerPrintMode,
} from '../../components/receipt/ReceiptViews';

export function InvoicesPage() {
  const { user } = useAuth();
  const { site } = useSiteConfig();
  const { notify } = useToast();
  const isSuperAdmin = user?.role_name === 'super_admin';

  const [invoices, setInvoices] = useState<Invoice[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');
  const [methodFilter, setMethodFilter] = useState('');

  const [selected, setSelected] = useState<Invoice | null>(null);
  const [printView, setPrintView] = useState<'80mm' | 'a4'>('80mm');
  const [cancelTarget, setCancelTarget] = useState<Invoice | null>(null);
  const [cancelStatus, setCancelStatus] = useState<'cancelled' | 'refunded'>('cancelled');
  const [cancelReason, setCancelReason] = useState('');
  const [cancelling, setCancelling] = useState(false);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const qs = new URLSearchParams();
      if (search.trim()) qs.set('search', search.trim());
      if (statusFilter) qs.set('status', statusFilter);
      if (methodFilter) qs.set('payment_method', methodFilter);
      const data = await api.get<Invoice[]>(`/invoices${qs.toString() ? `?${qs.toString()}` : ''}`);
      setInvoices(data);
    } finally {
      setLoading(false);
    }
  }, [search, statusFilter, methodFilter]);

  useEffect(() => {
    void load();
  }, [load]);

  const openDetail = async (id: number) => {
    try {
      const detail = await api.get<Invoice>(`/invoices/${id}`);
      setSelected(detail);
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Unable to load invoice.', 'error');
    }
  };

  const handleCancel = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!cancelTarget) return;
    setCancelling(true);
    try {
      await api.post(`/invoices/${cancelTarget.id}/cancel`, {
        status: cancelStatus,
        reason: cancelReason,
      });
      notify(`Invoice ${cancelTarget.invoice_number} marked ${cancelStatus} and stock restored.`);
      setCancelTarget(null);
      setCancelReason('');
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Action failed.', 'error');
    } finally {
      setCancelling(false);
    }
  };

  const business: BusinessSettings | null = site?.business || null;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-ink">Invoices &amp; Billing History</h1>
        <p className="text-sm text-muted">
          Immutable billing archive. Reprint 80mm thermal or A4 invoices, download PDFs, or process cancellations with stock restoration.
        </p>
      </div>

      <Card className="p-4">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <div className="relative">
            <Search className="pointer-events-none absolute top-3 left-3 h-4 w-4 text-muted" aria-hidden="true" />
            <input
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search invoice number or customer..."
              className="min-h-10 w-full rounded-md border border-line bg-surface py-2 pr-3 pl-9 text-sm text-ink"
            />
          </div>
          <Dropdown
            value={statusFilter}
            onChange={setStatusFilter}
            options={[
              { value: '', label: 'All Statuses' },
              { value: 'completed', label: 'Completed' },
              { value: 'cancelled', label: 'Cancelled' },
              { value: 'refunded', label: 'Refunded' },
            ]}
          />
          <Dropdown
            value={methodFilter}
            onChange={setMethodFilter}
            options={[
              { value: '', label: 'All Payment Methods' },
              { value: 'cash', label: 'Cash' },
              { value: 'upi', label: 'UPI' },
              { value: 'card', label: 'Card' },
              { value: 'other', label: 'Other' },
            ]}
          />
        </div>
      </Card>

      {loading ? (
        <div className="py-12 text-center text-sm text-muted">Loading invoices...</div>
      ) : invoices.length === 0 ? (
        <EmptyState title="No invoices found" description="Completed bills from POS will appear here." />
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-line bg-canvas text-xs text-muted">
                  <th className="px-4 py-3 font-semibold">Invoice No</th>
                  <th className="px-4 py-3 font-semibold">Date &amp; Time</th>
                  <th className="px-4 py-3 font-semibold">Customer</th>
                  <th className="px-4 py-3 font-semibold">Cashier</th>
                  <th className="px-4 py-3 font-semibold">Payment</th>
                  <th className="px-4 py-3 text-right font-semibold">Total</th>
                  <th className="px-4 py-3 font-semibold">Status</th>
                  <th className="px-4 py-3 text-right font-semibold">Actions</th>
                </tr>
              </thead>
              <tbody>
                {invoices.map((inv) => (
                  <tr key={inv.id} className="border-b border-line last:border-0 hover:bg-canvas/60">
                    <td className="px-4 py-3 font-semibold text-ink">{inv.invoice_number}</td>
                    <td className="px-4 py-3 text-xs text-muted">{formatDateTime(inv.created_at)}</td>
                    <td className="px-4 py-3 text-ink">{inv.customer_name}</td>
                    <td className="px-4 py-3 text-xs text-muted">{inv.cashier_name}</td>
                    <td className="px-4 py-3 text-xs uppercase text-muted">{inv.payment_method}</td>
                    <td className="px-4 py-3 text-right font-semibold tabular-nums text-ink">
                      {formatCurrency(inv.grand_total)}
                    </td>
                    <td className="px-4 py-3">
                      <Badge tone={inv.status === 'completed' ? 'success' : 'danger'}>{inv.status}</Badge>
                    </td>
                    <td className="px-4 py-3 text-right">
                      <div className="inline-flex gap-1.5">
                        <Button variant="secondary" size="sm" onClick={() => openDetail(inv.id)}>
                          <Eye className="h-3.5 w-3.5" aria-hidden="true" />
                          <span>Receipt</span>
                        </Button>
                        {isSuperAdmin && inv.status === 'completed' && (
                          <Button
                            variant="ghost"
                            size="sm"
                            onClick={() => {
                              setCancelTarget(inv);
                              setCancelStatus('cancelled');
                              setCancelReason('');
                            }}
                            title="Cancel or Refund Invoice"
                            aria-label={`Cancel ${inv.invoice_number}`}
                          >
                            <Ban className="h-3.5 w-3.5 text-danger-text" aria-hidden="true" />
                          </Button>
                        )}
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
        open={Boolean(selected)}
        onClose={() => setSelected(null)}
        title={selected ? `Invoice ${selected.invoice_number}` : ''}
        size="lg"
        footer={
          selected && (
            <>
              <Button variant="secondary" onClick={() => setPrintView(printView === '80mm' ? 'a4' : '80mm')}>
                View {printView === '80mm' ? 'A4 Invoice' : '80mm Thermal'}
              </Button>
              <a
                href={`/api/v1/invoices/${selected.id}/pdf`}
                target="_blank"
                rel="noreferrer"
                className="inline-flex min-h-10 items-center gap-2 rounded-md border border-line bg-surface px-4 py-2 text-sm font-medium text-ink hover:bg-subtle"
              >
                <Download className="h-4 w-4" aria-hidden="true" />
                <span>PDF</span>
              </a>
              <Button onClick={() => triggerPrintMode(printView)}>
                <Printer className="h-4 w-4" aria-hidden="true" />
                <span>Print</span>
              </Button>
            </>
          )
        }
      >
        {selected && (
          <div className="print-area">
            {printView === '80mm' ? (
              <PrintableReceipt80mm invoice={selected} business={business} />
            ) : (
              <PrintableInvoiceA4 invoice={selected} business={business} />
            )}
          </div>
        )}
      </Modal>

      <Modal
        open={Boolean(cancelTarget)}
        onClose={() => setCancelTarget(null)}
        title={`Cancel / Refund ${cancelTarget?.invoice_number ?? ''}`}
        subtitle="The invoice stays in financial history and all billed quantities are restored to inventory."
        size="sm"
        footer={
          <>
            <Button variant="secondary" onClick={() => setCancelTarget(null)}>Close</Button>
            <Button type="submit" form="cancel-bill-form" variant="destructive" loading={cancelling}>
              Confirm {cancelStatus === 'refunded' ? 'Refund' : 'Cancellation'}
            </Button>
          </>
        }
      >
        <form id="cancel-bill-form" onSubmit={handleCancel} className="space-y-4">
          <Dropdown
            label="Action Type"
            value={cancelStatus}
            onChange={(v) => setCancelStatus(v as 'cancelled' | 'refunded')}
            options={[
              { value: 'cancelled', label: 'Cancel Invoice' },
              { value: 'refunded', label: 'Refund Invoice' },
            ]}
          />
          <Textarea
            label="Reason"
            required
            value={cancelReason}
            onChange={(e) => setCancelReason(e.target.value)}
            placeholder="e.g., Customer returned unopened box"
          />
        </form>
      </Modal>
    </div>
  );
}
