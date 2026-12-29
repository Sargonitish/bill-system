import React, { useCallback, useEffect, useMemo, useState } from 'react';
import {
  Download,
  Minus,
  Plus,
  Printer,
  RotateCcw,
  Search,
  ShoppingCart,
  Trash2,
} from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import type { BusinessSettings, Category, Invoice, Product } from '../../lib/types';
import { formatCurrency, formatNumber, unitStep } from '../../lib/format';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';
import {
  PrintableInvoiceA4,
  PrintableReceipt80mm,
  triggerPrintMode,
} from '../../components/receipt/ReceiptViews';

interface CartLine {
  product: Product;
  quantity: number;
}

export function PosPage() {
  const { notify } = useToast();
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [settings, setSettings] = useState<BusinessSettings | null>(null);
  const [loading, setLoading] = useState(true);

  const [search, setSearch] = useState('');
  const [selectedCat, setSelectedCat] = useState<number>(0);

  const [cart, setCart] = useState<CartLine[]>([]);
  const [customerName, setCustomerName] = useState('');
  const [customerPhone, setCustomerPhone] = useState('');
  const [discountType, setDiscountType] = useState<'none' | 'flat' | 'percent'>('none');
  const [discountValue, setDiscountValue] = useState('0');
  const [paymentMethod, setPaymentMethod] = useState<'cash' | 'upi' | 'card' | 'other'>('cash');
  const [paymentRef, setPaymentRef] = useState('');
  const [cashReceived, setCashReceived] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const [completedInvoice, setCompletedInvoice] = useState<Invoice | null>(null);
  const [printView, setPrintView] = useState<'80mm' | 'a4'>('80mm');

  const loadCatalog = useCallback(async () => {
    setLoading(true);
    try {
      const res = await api.get<{
        products: Product[];
        categories: Category[];
        settings: BusinessSettings;
      }>('/pos/catalog');
      setProducts(res.products);
      setCategories(res.categories);
      setSettings(res.settings);
      if (res.settings?.default_receipt_format) {
        setPrintView(res.settings.default_receipt_format);
      }
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadCatalog();
  }, [loadCatalog]);

  const filteredProducts = useMemo(() => {
    const q = search.trim().toLowerCase();
    return products.filter((p) => {
      if (selectedCat > 0 && p.category_id !== selectedCat) return false;
      if (q && !p.name.toLowerCase().includes(q) && !p.sku.toLowerCase().includes(q)) return false;
      return true;
    });
  }, [products, search, selectedCat]);

  const addToCart = (product: Product) => {
    const avail = product.available_quantity ?? 0;
    if (!product.is_available || avail <= 0) {
      notify(`${product.name} is out of stock.`, 'error');
      return;
    }
    const step = unitStep(product.unit);
    setCart((prev) => {
      const idx = prev.findIndex((c) => c.product.id === product.id);
      if (idx >= 0) {
        const nextQty = Number((prev[idx].quantity + step).toFixed(3));
        if (nextQty > avail) {
          notify(`Only ${formatNumber(avail)} ${product.unit} available.`, 'error');
          return prev;
        }
        const clone = [...prev];
        clone[idx] = { ...clone[idx], quantity: nextQty };
        return clone;
      }
      const startQty = Math.min(step, avail);
      return [...prev, { product, quantity: startQty }];
    });
  };

  const updateQty = (productId: number, nextQty: number) => {
    setCart((prev) => {
      if (nextQty <= 0) return prev.filter((c) => c.product.id !== productId);
      return prev.map((c) => {
        if (c.product.id !== productId) return c;
        const max = c.product.available_quantity ?? 0;
        const clamped = Math.min(max, Number(nextQty.toFixed(3)));
        return { ...c, quantity: clamped };
      });
    });
  };

  const clearCart = () => {
    setCart([]);
    setCustomerName('');
    setCustomerPhone('');
    setDiscountType('none');
    setDiscountValue('0');
    setPaymentRef('');
    setCashReceived('');
  };

  const totals = useMemo(() => {
    const subtotal = cart.reduce((acc, c) => acc + c.product.selling_price * c.quantity, 0);
    const dv = Math.max(0, Number(discountValue) || 0);
    let discount = 0;
    if (discountType === 'flat') discount = Math.min(subtotal, dv);
    if (discountType === 'percent') discount = Math.min(subtotal, subtotal * (Math.min(100, dv) / 100));
    const afterDisc = Math.max(0, subtotal - discount);
    const taxEnabled = settings?.tax_enabled ?? true;
    const taxRate = taxEnabled ? Number(settings?.tax_rate ?? 0) : 0;
    const taxInclusive = settings?.tax_inclusive ?? false;

    let tax = 0;
    let grand = afterDisc;
    if (taxRate > 0) {
      if (taxInclusive) {
        const base = afterDisc / (1 + taxRate / 100);
        tax = afterDisc - base;
        grand = afterDisc;
      } else {
        tax = afterDisc * (taxRate / 100);
        grand = afterDisc + tax;
      }
    }
    const received = paymentMethod === 'cash' ? Number(cashReceived || 0) : grand;
    const change = paymentMethod === 'cash' ? Math.max(0, received - grand) : 0;
    return { subtotal, discount, tax, grand, change, received };
  }, [cart, discountType, discountValue, settings, paymentMethod, cashReceived]);

  const handleCheckout = async () => {
    if (cart.length === 0) {
      notify('Add at least one item to generate a bill.', 'error');
      return;
    }
    if (paymentMethod === 'cash' && Number(cashReceived || 0) < Number(totals.grand.toFixed(2))) {
      notify('Cash received must cover the payable total.', 'error');
      return;
    }
    setSubmitting(true);
    try {
      const invoice = await api.post<Invoice>('/pos/checkout', {
        items: cart.map((c) => ({ product_id: c.product.id, quantity: c.quantity })),
        customer_name: customerName.trim(),
        customer_phone: customerPhone.trim(),
        discount_type: discountType,
        discount_value: Number(discountValue || 0),
        payment_method: paymentMethod,
        payment_reference: paymentRef.trim(),
        cash_received: paymentMethod === 'cash' ? Number(cashReceived || 0) : totals.grand,
      });
      setCompletedInvoice(invoice);
      notify(`Bill ${invoice.invoice_number} generated.`);
      clearCart();
      await loadCatalog();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Checkout failed.', 'error');
    } finally {
      setSubmitting(false);
    }
  };

  const enabledPayments = (settings?.payment_methods || [
    { key: 'cash', label: 'Cash', enabled: true },
    { key: 'upi', label: 'UPI', enabled: true },
    { key: 'card', label: 'Card', enabled: true },
    { key: 'other', label: 'Other', enabled: true },
  ]).filter((m) => m.enabled);

  const sym = settings?.currency_symbol || '₹';

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h1 className="font-display text-2xl font-bold text-ink">Point of Sale (POS)</h1>
          <p className="text-xs text-muted">Fast counter billing with instant stock update and 80mm / A4 receipt printing.</p>
        </div>
        <Button variant="secondary" size="sm" onClick={clearCart} disabled={cart.length === 0}>
          <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
          <span>Reset Bill</span>
        </Button>
      </div>

      <div className="grid grid-cols-1 gap-5 xl:grid-cols-12">
        <div className="space-y-4 xl:col-span-7">
          <Card className="p-3.5">
            <div className="relative">
              <Search className="pointer-events-none absolute top-3 left-3 h-4 w-4 text-muted" aria-hidden="true" />
              <input
                type="search"
                value={search}
                onChange={(e) => setSearch(e.target.value)}
                placeholder="Search products by name or SKU..."
                className="min-h-10 w-full rounded-md border border-line bg-surface py-2 pr-3 pl-9 text-sm text-ink"
              />
            </div>

            <div className="mt-3 flex flex-wrap gap-1.5">
              <button
                type="button"
                onClick={() => setSelectedCat(0)}
                className={`rounded-full border px-3 py-1 text-xs font-semibold transition ${
                  selectedCat === 0
                    ? 'border-primary bg-primary text-[var(--action-primary-text)]'
                    : 'border-line bg-surface text-ink hover:bg-subtle'
                }`}
              >
                All Items
              </button>
              {categories.map((cat) => (
                <button
                  key={cat.id}
                  type="button"
                  onClick={() => setSelectedCat(cat.id)}
                  className={`rounded-full border px-3 py-1 text-xs font-semibold transition ${
                    selectedCat === cat.id
                      ? 'border-primary bg-primary text-[var(--action-primary-text)]'
                      : 'border-line bg-surface text-ink hover:bg-subtle'
                  }`}
                >
                  {cat.name}
                </button>
              ))}
            </div>
          </Card>

          {loading ? (
            <div className="py-12 text-center text-sm text-muted">Loading POS catalog...</div>
          ) : (
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
              {filteredProducts.map((p) => {
                const avail = p.available_quantity ?? 0;
                const disabled = !p.is_available || avail <= 0;
                return (
                  <button
                    key={p.id}
                    type="button"
                    disabled={disabled}
                    onClick={() => addToCart(p)}
                    className={`flex flex-col overflow-hidden rounded-xl border border-line bg-surface text-left transition ${
                      disabled
                        ? 'cursor-not-allowed opacity-55'
                        : 'hover:border-primary hover:shadow-sm active:scale-[0.99]'
                    }`}
                  >
                    {p.primary_image && (
                      <img src={p.primary_image} alt={p.name} className="h-24 w-full object-cover" />
                    )}
                    <div className="flex flex-1 flex-col justify-between p-3">
                      <div>
                        <div className="line-clamp-2 text-sm font-semibold text-ink">{p.name}</div>
                        <div className="mt-0.5 text-[11px] text-muted">{p.sku}</div>
                      </div>
                      <div className="mt-2 flex items-center justify-between gap-1">
                        <span className="text-sm font-bold tabular-nums text-primary">
                          {formatCurrency(p.selling_price, sym)}
                        </span>
                        <Badge tone={avail <= 0 ? 'danger' : avail <= (p.min_stock_level ?? 5) ? 'warning' : 'success'}>
                          {avail <= 0 ? 'Out' : `${formatNumber(avail)} ${p.unit}`}
                        </Badge>
                      </div>
                    </div>
                  </button>
                );
              })}
            </div>
          )}
        </div>

        <Card className="flex flex-col p-4 xl:col-span-5">
          <div className="flex items-center justify-between border-b border-line pb-3">
            <div className="flex items-center gap-2">
              <ShoppingCart className="h-4 w-4 text-primary" aria-hidden="true" />
              <h2 className="text-base font-semibold text-ink">Current Bill</h2>
            </div>
            <Badge tone="primary">{cart.length} items</Badge>
          </div>

          <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
            <Input
              placeholder="Customer name (optional)"
              value={customerName}
              onChange={(e) => setCustomerName(e.target.value)}
            />
            <Input
              placeholder="Phone (optional)"
              value={customerPhone}
              onChange={(e) => setCustomerPhone(e.target.value)}
            />
          </div>

          <div className="my-3 max-h-64 flex-1 space-y-2 overflow-y-auto pr-1">
            {cart.length === 0 ? (
              <div className="rounded-lg border border-dashed border-line py-8 text-center text-xs text-muted">
                Click any bakery item on the left to add it to this bill.
              </div>
            ) : (
              cart.map((line) => {
                const step = unitStep(line.product.unit);
                return (
                  <div
                    key={line.product.id}
                    className="flex items-center justify-between gap-2 rounded-lg border border-line bg-canvas px-3 py-2"
                  >
                    <div className="min-w-0 flex-1">
                      <div className="truncate text-sm font-semibold text-ink">{line.product.name}</div>
                      <div className="text-xs text-muted">
                        {formatCurrency(line.product.selling_price, sym)} / {line.product.unit}
                      </div>
                    </div>
                    <div className="flex items-center gap-1">
                      <button
                        type="button"
                        aria-label="Decrease quantity"
                        onClick={() => updateQty(line.product.id, line.quantity - step)}
                        className="flex h-7 w-7 items-center justify-center rounded border border-line bg-surface text-ink hover:bg-subtle"
                      >
                        <Minus className="h-3.5 w-3.5" aria-hidden="true" />
                      </button>
                      <input
                        type="number"
                        step={step}
                        min="0"
                        value={line.quantity}
                        onChange={(e) => updateQty(line.product.id, Number(e.target.value))}
                        aria-label={`Quantity for ${line.product.name}`}
                        className="w-14 rounded border border-line bg-surface py-1 text-center text-xs font-semibold tabular-nums text-ink"
                      />
                      <button
                        type="button"
                        aria-label="Increase quantity"
                        onClick={() => updateQty(line.product.id, line.quantity + step)}
                        className="flex h-7 w-7 items-center justify-center rounded border border-line bg-surface text-ink hover:bg-subtle"
                      >
                        <Plus className="h-3.5 w-3.5" aria-hidden="true" />
                      </button>
                    </div>
                    <div className="w-20 text-right text-sm font-semibold tabular-nums text-ink">
                      {formatCurrency(line.product.selling_price * line.quantity, sym)}
                    </div>
                    <button
                      type="button"
                      onClick={() => updateQty(line.product.id, 0)}
                      aria-label={`Remove ${line.product.name}`}
                      className="rounded p-1 text-muted hover:text-danger-text"
                    >
                      <Trash2 className="h-4 w-4" aria-hidden="true" />
                    </button>
                  </div>
                );
              })
            )}
          </div>

          <div className="space-y-3 border-t border-line pt-3">
            <div className="grid grid-cols-2 gap-2">
              <Dropdown
                label="Discount"
                value={discountType}
                onChange={(v) => setDiscountType(v as 'none' | 'flat' | 'percent')}
                options={[
                  { value: 'none', label: 'No Discount' },
                  { value: 'flat', label: `Flat (${sym})` },
                  { value: 'percent', label: 'Percentage (%)' },
                ]}
              />
              <Input
                label="Discount Value"
                type="number"
                min="0"
                step="0.01"
                disabled={discountType === 'none'}
                value={discountValue}
                onChange={(e) => setDiscountValue(e.target.value)}
              />
            </div>

            <div>
              <div className="mb-1.5 text-sm font-medium text-ink">Payment Method</div>
              <div className="grid grid-cols-4 gap-1.5">
                {enabledPayments.map((pm) => (
                  <button
                    key={pm.key}
                    type="button"
                    onClick={() => setPaymentMethod(pm.key)}
                    className={`rounded-md border py-2 text-xs font-semibold transition ${
                      paymentMethod === pm.key
                        ? 'border-primary bg-primary text-[var(--action-primary-text)]'
                        : 'border-line bg-surface text-ink hover:bg-subtle'
                    }`}
                  >
                    {pm.label}
                  </button>
                ))}
              </div>
            </div>

            {paymentMethod === 'cash' ? (
              <div className="space-y-2">
                <Input
                  label={`Cash Received (${sym})`}
                  type="number"
                  step="0.01"
                  min="0"
                  value={cashReceived}
                  onChange={(e) => setCashReceived(e.target.value)}
                  placeholder={totals.grand.toFixed(2)}
                />
                <div className="flex flex-wrap gap-1.5">
                  {[
                    { label: 'Exact', val: Number(totals.grand.toFixed(2)) },
                    { label: `${sym}100`, val: 100 },
                    { label: `${sym}200`, val: 200 },
                    { label: `${sym}500`, val: 500 },
                    { label: `${sym}1000`, val: 1000 },
                  ].map((chip) => (
                    <button
                      key={chip.label}
                      type="button"
                      onClick={() => setCashReceived(String(chip.val))}
                      className="rounded border border-line bg-canvas px-2.5 py-1 text-xs font-medium text-ink hover:bg-subtle"
                    >
                      {chip.label}
                    </button>
                  ))}
                </div>
              </div>
            ) : (
              <Input
                label="Transaction / Reference Note (optional)"
                value={paymentRef}
                onChange={(e) => setPaymentRef(e.target.value)}
                placeholder="UPI ref or last 4 digits"
              />
            )}

            <div className="space-y-1.5 rounded-lg border border-line bg-canvas p-3 text-sm">
              <div className="flex justify-between text-xs text-muted">
                <span>Subtotal</span>
                <span className="tabular-nums">{formatCurrency(totals.subtotal, sym)}</span>
              </div>
              {totals.discount > 0 && (
                <div className="flex justify-between text-xs text-muted">
                  <span>Discount</span>
                  <span className="tabular-nums">- {formatCurrency(totals.discount, sym)}</span>
                </div>
              )}
              {settings?.tax_enabled && (
                <div className="flex justify-between text-xs text-muted">
                  <span>
                    {settings.tax_label || 'GST'} ({settings.tax_rate}%)
                    {settings.tax_inclusive ? ' incl.' : ''}
                  </span>
                  <span className="tabular-nums">{formatCurrency(totals.tax, sym)}</span>
                </div>
              )}
              <div className="flex justify-between border-t border-line pt-2 text-lg font-bold text-ink">
                <span>Payable</span>
                <span className="tabular-nums">{formatCurrency(totals.grand, sym)}</span>
              </div>
              {paymentMethod === 'cash' && Number(cashReceived || 0) >= totals.grand && totals.grand > 0 && (
                <div className="flex justify-between text-xs font-semibold text-success-text">
                  <span>Balance / Change Due</span>
                  <span className="tabular-nums">{formatCurrency(totals.change, sym)}</span>
                </div>
              )}
            </div>

            <Button
              size="lg"
              className="w-full"
              loading={submitting}
              disabled={cart.length === 0}
              onClick={handleCheckout}
            >
              Generate Bill ({formatCurrency(totals.grand, sym)})
            </Button>
          </div>
        </Card>
      </div>

      <Modal
        open={Boolean(completedInvoice)}
        onClose={() => setCompletedInvoice(null)}
        title={completedInvoice ? `Bill ${completedInvoice.invoice_number} Generated` : ''}
        size="lg"
        footer={
          completedInvoice && (
            <>
              <Button variant="secondary" onClick={() => setPrintView(printView === '80mm' ? 'a4' : '80mm')}>
                Switch to {printView === '80mm' ? 'A4 Invoice' : '80mm Thermal'}
              </Button>
              <a
                href={`/api/v1/invoices/${completedInvoice.id}/pdf`}
                target="_blank"
                rel="noreferrer"
                className="inline-flex min-h-10 items-center gap-2 rounded-md border border-line bg-surface px-4 py-2 text-sm font-medium text-ink hover:bg-subtle"
              >
                <Download className="h-4 w-4" aria-hidden="true" />
                <span>Download PDF</span>
              </a>
              <Button onClick={() => triggerPrintMode(printView)}>
                <Printer className="h-4 w-4" aria-hidden="true" />
                <span>Print {printView === '80mm' ? '80mm Receipt' : 'A4 Invoice'}</span>
              </Button>
            </>
          )
        }
      >
        {completedInvoice && (
          <div className="print-area">
            {printView === '80mm' ? (
              <PrintableReceipt80mm invoice={completedInvoice} business={settings} />
            ) : (
              <PrintableInvoiceA4 invoice={completedInvoice} business={settings} />
            )}
          </div>
        )}
      </Modal>
    </div>
  );
}
