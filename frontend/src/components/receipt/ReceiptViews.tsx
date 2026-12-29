import React from 'react';
import type { BusinessSettings, Invoice } from '../../lib/types';
import { formatCurrency, formatDateTime, formatNumber } from '../../lib/format';

export function PrintableReceipt80mm({
  invoice,
  business,
}: {
  invoice: Invoice;
  business: BusinessSettings | null;
}) {
  const sym = business?.currency_symbol || '₹';
  return (
    <div className="mx-auto w-full max-w-[320px] rounded-lg border border-line bg-surface p-4 font-mono text-xs text-ink">
      <div className="text-center">
        <div className="text-sm font-bold uppercase tracking-wide">
          {business?.bakery_name || 'Hearth & Crumb Bakery'}
        </div>
        {business?.address && <div className="mt-1 text-[11px] text-muted">{business.address}</div>}
        {business?.phone && <div className="text-[11px] text-muted">Ph: {business.phone}</div>}
        {business?.gstin && business.show_gstin_on_receipt !== false && (
          <div className="text-[11px] text-muted">GSTIN: {business.gstin}</div>
        )}
        {business?.receipt_header_text && (
          <div className="mt-1 border-t border-dashed border-line pt-1 text-[10px] text-muted">
            {business.receipt_header_text}
          </div>
        )}
      </div>

      <div className="my-2.5 space-y-0.5 border-y border-dashed border-line py-2 text-[11px]">
        <div className="flex justify-between">
          <span>Bill No:</span>
          <span className="font-bold">{invoice.invoice_number}</span>
        </div>
        <div className="flex justify-between">
          <span>Date:</span>
          <span>{formatDateTime(invoice.created_at)}</span>
        </div>
        <div className="flex justify-between">
          <span>Customer:</span>
          <span>{invoice.customer_name || 'Walk-in'}</span>
        </div>
        {business?.show_cashier_on_receipt !== false && (
          <div className="flex justify-between">
            <span>Cashier:</span>
            <span>{invoice.cashier_name}</span>
          </div>
        )}
      </div>

      <table className="w-full text-[11px]">
        <thead>
          <tr className="border-b border-dashed border-line text-left">
            <th className="py-1">Item</th>
            <th className="py-1 text-right">Qty</th>
            <th className="py-1 text-right">Amt</th>
          </tr>
        </thead>
        <tbody>
          {(invoice.items || []).map((item) => (
            <tr key={item.id} className="border-b border-dotted border-line">
              <td className="py-1 pr-1">
                <div className="font-medium">{item.product_name_snapshot}</div>
                <div className="text-[10px] text-muted">
                  {formatCurrency(item.unit_price, sym)} / {item.unit_snapshot}
                </div>
              </td>
              <td className="py-1 text-right tabular-nums">{formatNumber(item.quantity)}</td>
              <td className="py-1 text-right tabular-nums">{formatCurrency(item.line_total, sym)}</td>
            </tr>
          ))}
        </tbody>
      </table>

      <div className="mt-2.5 space-y-1 border-b border-dashed border-line pb-2 text-[11px]">
        <div className="flex justify-between">
          <span>Subtotal</span>
          <span className="tabular-nums">{formatCurrency(invoice.subtotal, sym)}</span>
        </div>
        {invoice.discount_amount > 0 && (
          <div className="flex justify-between">
            <span>Discount</span>
            <span className="tabular-nums">- {formatCurrency(invoice.discount_amount, sym)}</span>
          </div>
        )}
        {(invoice.tax_amount > 0 || invoice.tax_rate > 0) && (
          <div className="flex justify-between">
            <span>
              {business?.tax_label || 'GST'} ({invoice.tax_rate}%)
            </span>
            <span className="tabular-nums">{formatCurrency(invoice.tax_amount, sym)}</span>
          </div>
        )}
        <div className="flex justify-between pt-1 text-sm font-bold">
          <span>TOTAL</span>
          <span className="tabular-nums">{formatCurrency(invoice.grand_total, sym)}</span>
        </div>
        <div className="flex justify-between pt-1">
          <span>Payment ({invoice.payment_method.toUpperCase()})</span>
          <span className="tabular-nums">{formatCurrency(invoice.cash_received, sym)}</span>
        </div>
        {invoice.payment_method === 'cash' && invoice.change_due > 0 && (
          <div className="flex justify-between">
            <span>Change Returned</span>
            <span className="tabular-nums">{formatCurrency(invoice.change_due, sym)}</span>
          </div>
        )}
      </div>

      {invoice.status !== 'completed' && (
        <div className="mt-2 rounded border border-line bg-danger-bg p-1.5 text-center font-bold uppercase text-danger-text">
          Status: {invoice.status}
        </div>
      )}

      <div className="mt-3 text-center text-[10px] text-muted">
        {business?.receipt_footer_text || 'Thank you for visiting Hearth & Crumb Bakery.'}
      </div>
    </div>
  );
}

export function PrintableInvoiceA4({
  invoice,
  business,
}: {
  invoice: Invoice;
  business: BusinessSettings | null;
}) {
  const sym = business?.currency_symbol || '₹';
  return (
    <div className="mx-auto w-full rounded-lg border border-line bg-surface p-6 text-sm text-ink">
      <div className="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-4">
        <div>
          <h3 className="text-xl font-bold text-ink">
            {business?.bakery_name || 'Hearth & Crumb Bakery'}
          </h3>
          {business?.address && <p className="mt-1 max-w-md text-xs text-muted">{business.address}</p>}
          <p className="mt-0.5 text-xs text-muted">
            {[business?.phone, business?.email].filter(Boolean).join(' | ')}
          </p>
          {business?.gstin && <p className="mt-0.5 text-xs font-medium text-ink">GSTIN: {business.gstin}</p>}
        </div>
        <div className="text-right">
          <div className="text-base font-bold uppercase tracking-wider text-primary">Tax Invoice</div>
          <div className="mt-1 font-semibold tabular-nums">{invoice.invoice_number}</div>
          <div className="text-xs text-muted">{formatDateTime(invoice.created_at)}</div>
          <div className="mt-1 text-xs uppercase text-muted">
            Payment: {invoice.payment_method} | Status: {invoice.status}
          </div>
        </div>
      </div>

      <div className="my-4 grid grid-cols-1 gap-3 rounded-lg bg-canvas p-3 text-xs sm:grid-cols-2">
        <div>
          <span className="font-semibold text-muted">Billed To: </span>
          <span className="font-medium text-ink">{invoice.customer_name || 'Walk-in Customer'}</span>
          {invoice.customer_phone && <span className="text-muted"> ({invoice.customer_phone})</span>}
        </div>
        <div className="sm:text-right">
          <span className="font-semibold text-muted">Cashier: </span>
          <span className="font-medium text-ink">{invoice.cashier_name}</span>
        </div>
      </div>

      <table className="w-full border-collapse text-xs">
        <thead>
          <tr className="border-b border-line bg-subtle text-left text-ink">
            <th className="px-3 py-2">#</th>
            <th className="px-3 py-2">Product</th>
            <th className="px-3 py-2 text-right">Qty</th>
            <th className="px-3 py-2">Unit</th>
            <th className="px-3 py-2 text-right">Rate</th>
            <th className="px-3 py-2 text-right">Amount</th>
          </tr>
        </thead>
        <tbody>
          {(invoice.items || []).map((item, i) => (
            <tr key={item.id} className="border-b border-line">
              <td className="px-3 py-2 text-muted">{i + 1}</td>
              <td className="px-3 py-2 font-medium text-ink">
                {item.product_name_snapshot}
                <span className="ml-1.5 text-[11px] text-muted">({item.sku_snapshot})</span>
              </td>
              <td className="px-3 py-2 text-right tabular-nums">{formatNumber(item.quantity)}</td>
              <td className="px-3 py-2 text-muted">{item.unit_snapshot}</td>
              <td className="px-3 py-2 text-right tabular-nums">{formatCurrency(item.unit_price, sym)}</td>
              <td className="px-3 py-2 text-right font-medium tabular-nums">
                {formatCurrency(item.line_total, sym)}
              </td>
            </tr>
          ))}
        </tbody>
      </table>

      <div className="mt-4 flex justify-end">
        <div className="w-full max-w-xs space-y-1.5 text-xs">
          <div className="flex justify-between">
            <span className="text-muted">Subtotal</span>
            <span className="tabular-nums">{formatCurrency(invoice.subtotal, sym)}</span>
          </div>
          {invoice.discount_amount > 0 && (
            <div className="flex justify-between">
              <span className="text-muted">Discount</span>
              <span className="tabular-nums">- {formatCurrency(invoice.discount_amount, sym)}</span>
            </div>
          )}
          <div className="flex justify-between">
            <span className="text-muted">
              {business?.tax_label || 'GST'} ({invoice.tax_rate}%)
            </span>
            <span className="tabular-nums">{formatCurrency(invoice.tax_amount, sym)}</span>
          </div>
          <div className="flex justify-between border-t border-line pt-2 text-base font-bold text-ink">
            <span>Grand Total</span>
            <span className="tabular-nums">{formatCurrency(invoice.grand_total, sym)}</span>
          </div>
          {invoice.payment_method === 'cash' && (
            <>
              <div className="flex justify-between text-muted">
                <span>Cash Received</span>
                <span className="tabular-nums">{formatCurrency(invoice.cash_received, sym)}</span>
              </div>
              <div className="flex justify-between text-muted">
                <span>Change Returned</span>
                <span className="tabular-nums">{formatCurrency(invoice.change_due, sym)}</span>
              </div>
            </>
          )}
        </div>
      </div>

      <p className="mt-6 border-t border-line pt-3 text-center text-xs text-muted">
        {business?.receipt_footer_text || 'Thank you for visiting Hearth & Crumb Bakery.'}
      </p>
    </div>
  );
}

export function triggerPrintMode(mode: '80mm' | 'a4'): void {
  document.body.classList.remove('print-mode-80mm', 'print-mode-a4');
  document.body.classList.add(mode === '80mm' ? 'print-mode-80mm' : 'print-mode-a4');
  window.print();
}
