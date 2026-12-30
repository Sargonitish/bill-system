import React, { useCallback, useEffect, useState } from 'react';
import { Cake, Calendar, CheckCircle2, Clock, Pencil, Plus, Printer, Search, Upload } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import { formatCurrency, formatDate } from '../../lib/format';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, EmptyState, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input, Textarea } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';

interface CakeOrder {
  id: number;
  order_number: string;
  customer_name: string;
  customer_phone: string;
  customer_email: string | null;
  flavor: string;
  weight_kg: number;
  eggless: boolean;
  tiers: number;
  message_on_cake: string;
  design_notes: string;
  reference_image_path: string | null;
  pickup_date: string;
  pickup_time: string;
  delivery_type: 'pickup' | 'delivery';
  delivery_address: string;
  total_amount: number;
  advance_paid: number;
  balance_due: number;
  advance_payment_method: string | null;
  final_payment_method: string | null;
  status: 'pending' | 'confirmed' | 'baking' | 'decorating' | 'ready' | 'delivered' | 'cancelled';
  source: 'counter' | 'website';
  created_at: string;
}

interface ScheduleResponse {
  today_date: string;
  tomorrow_date: string;
  today: CakeOrder[];
  tomorrow: CakeOrder[];
  upcoming: CakeOrder[];
  counts: Record<string, number>;
  pending_balance_due: number;
}

const STATUS_NEXT: Record<string, { status: CakeOrder['status']; label: string } | undefined> = {
  pending: { status: 'confirmed', label: 'Confirm Order' },
  confirmed: { status: 'baking', label: 'Start Baking' },
  baking: { status: 'decorating', label: 'Move to Decorating' },
  decorating: { status: 'ready', label: 'Mark Ready' },
  ready: { status: 'delivered', label: 'Mark Delivered' },
};

function statusTone(status: CakeOrder['status']): 'neutral' | 'success' | 'warning' | 'danger' | 'primary' {
  if (status === 'ready' || status === 'delivered') return 'success';
  if (status === 'baking' || status === 'decorating') return 'primary';
  if (status === 'pending' || status === 'confirmed') return 'warning';
  return 'danger';
}

export function CakeOrdersPage() {
  const { notify } = useToast();
  const [tab, setTab] = useState<'schedule' | 'all'>('schedule');
  const [schedule, setSchedule] = useState<ScheduleResponse | null>(null);
  const [orders, setOrders] = useState<CakeOrder[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState('');

  // Create / Edit modal
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<CakeOrder | null>(null);
  const [saving, setSaving] = useState(false);
  const [uploading, setUploading] = useState(false);

  const [customerName, setCustomerName] = useState('');
  const [customerPhone, setCustomerPhone] = useState('');
  const [customerEmail, setCustomerEmail] = useState('');
  const [flavor, setFlavor] = useState('');
  const [weightKg, setWeightKg] = useState('1');
  const [tiers, setTiers] = useState('1');
  const [eggless, setEggless] = useState(false);
  const [messageOnCake, setMessageOnCake] = useState('');
  const [designNotes, setDesignNotes] = useState('');
  const [refImg, setRefImg] = useState('');
  const [pickupDate, setPickupDate] = useState(new Date().toISOString().slice(0, 10));
  const [pickupTime, setPickupTime] = useState('17:00');
  const [deliveryType, setDeliveryType] = useState<'pickup' | 'delivery'>('pickup');
  const [deliveryAddress, setDeliveryAddress] = useState('');
  const [totalAmount, setTotalAmount] = useState('1200');
  const [advancePaid, setAdvancePaid] = useState('500');
  const [advanceMethod, setAdvanceMethod] = useState('upi');

  // Deliver + collect balance modal
  const [deliverTarget, setDeliverTarget] = useState<CakeOrder | null>(null);
  const [finalPayMethod, setFinalPayMethod] = useState('cash');

  // Printable KOT modal
  const [kotOrder, setKotOrder] = useState<CakeOrder | null>(null);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const qs = new URLSearchParams();
      if (search.trim()) qs.set('search', search.trim());
      if (statusFilter) qs.set('status', statusFilter);
      const [sched, list] = await Promise.all([
        api.get<ScheduleResponse>('/cake-orders/schedule'),
        api.get<CakeOrder[]>(`/cake-orders${qs.toString() ? `?${qs.toString()}` : ''}`),
      ]);
      setSchedule(sched);
      setOrders(list);
    } finally {
      setLoading(false);
    }
  }, [search, statusFilter]);

  useEffect(() => {
    void load();
  }, [load]);

  const openCreate = () => {
    setEditing(null);
    setCustomerName('');
    setCustomerPhone('');
    setCustomerEmail('');
    setFlavor('Belgian Dark Chocolate Truffle');
    setWeightKg('1');
    setTiers('1');
    setEggless(false);
    setMessageOnCake('');
    setDesignNotes('');
    setRefImg('');
    setPickupDate(new Date().toISOString().slice(0, 10));
    setPickupTime('17:00');
    setDeliveryType('pickup');
    setDeliveryAddress('');
    setTotalAmount('1250');
    setAdvancePaid('500');
    setAdvanceMethod('upi');
    setModalOpen(true);
  };

  const openEdit = (o: CakeOrder) => {
    setEditing(o);
    setCustomerName(o.customer_name);
    setCustomerPhone(o.customer_phone);
    setCustomerEmail(o.customer_email || '');
    setFlavor(o.flavor);
    setWeightKg(String(o.weight_kg));
    setTiers(String(o.tiers));
    setEggless(o.eggless);
    setMessageOnCake(o.message_on_cake || '');
    setDesignNotes(o.design_notes || '');
    setRefImg(o.reference_image_path || '');
    setPickupDate(o.pickup_date);
    setPickupTime(o.pickup_time);
    setDeliveryType(o.delivery_type);
    setDeliveryAddress(o.delivery_address || '');
    setTotalAmount(String(o.total_amount));
    setAdvancePaid(String(o.advance_paid));
    setAdvanceMethod(o.advance_payment_method || 'upi');
    setModalOpen(true);
  };

  const handleUploadRef = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const f = e.target.files?.[0];
    if (!f) return;
    setUploading(true);
    try {
      const fd = new FormData();
      fd.append('image', f);
      const res = await api.upload<{ image_path: string }>('/cake-orders/upload', fd);
      setRefImg(res.image_path);
      notify('Reference design photo uploaded.');
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Upload failed.', 'error');
    } finally {
      setUploading(false);
    }
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      const payload = {
        customer_name: customerName,
        customer_phone: customerPhone,
        customer_email: customerEmail || undefined,
        flavor,
        weight_kg: Number(weightKg),
        tiers: Number(tiers || 1),
        eggless,
        message_on_cake: messageOnCake,
        design_notes: designNotes,
        reference_image_path: refImg || null,
        pickup_date: pickupDate,
        pickup_time: pickupTime,
        delivery_type: deliveryType,
        delivery_address: deliveryAddress,
        total_amount: Number(totalAmount),
        advance_paid: Number(advancePaid || 0),
        advance_payment_method: advanceMethod,
      };
      if (editing) {
        await api.put(`/cake-orders/${editing.id}`, payload);
        notify('Cake order updated.');
      } else {
        await api.post('/cake-orders', payload);
        notify('Custom cake order created.');
      }
      setModalOpen(false);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Could not save cake order.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const advanceStatus = async (order: CakeOrder, nextStatus: CakeOrder['status']) => {
    if (nextStatus === 'delivered' && order.balance_due > 0) {
      setDeliverTarget(order);
      setFinalPayMethod('cash');
      return;
    }
    try {
      await api.patch(`/cake-orders/${order.id}/status`, { status: nextStatus });
      notify(`${order.order_number} moved to ${nextStatus}.`);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Status update failed.', 'error');
    }
  };

  const confirmDeliver = async () => {
    if (!deliverTarget) return;
    setSaving(true);
    try {
      await api.patch(`/cake-orders/${deliverTarget.id}/status`, {
        status: 'delivered',
        collect_balance: true,
        final_payment_method: finalPayMethod,
      });
      notify(`${deliverTarget.order_number} delivered and balance settled.`);
      setDeliverTarget(null);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Update failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const renderOrderCard = (o: CakeOrder) => {
    const next = STATUS_NEXT[o.status];
    return (
      <Card key={o.id} className="flex flex-col justify-between p-4">
        <div className="space-y-2.5">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <span className="font-semibold text-ink">{o.order_number}</span>
            <div className="flex items-center gap-1.5">
              {o.source === 'website' && <Badge tone="primary">Website</Badge>}
              <Badge tone={statusTone(o.status)}>{o.status}</Badge>
            </div>
          </div>

          <div>
            <div className="font-display text-base font-bold text-ink">{o.flavor}</div>
            <div className="mt-0.5 text-xs text-muted">
              {o.weight_kg} kg | {o.tiers} tier(s) | {o.eggless ? 'Eggless' : 'With Egg'}
            </div>
          </div>

          {o.message_on_cake && (
            <div className="rounded-lg border border-line bg-canvas px-3 py-2 text-xs text-ink">
              <span className="font-semibold text-muted">Inscription: </span>
              &quot;{o.message_on_cake}&quot;
            </div>
          )}

          <div className="flex flex-wrap items-center gap-3 text-xs text-muted">
            <span className="inline-flex items-center gap-1 font-medium text-ink">
              <Clock className="h-3.5 w-3.5 text-primary" aria-hidden="true" />
              {formatDate(o.pickup_date)} at {o.pickup_time}
            </span>
            <span className="uppercase">{o.delivery_type}</span>
          </div>

          <div className="text-xs text-muted">
            {o.customer_name} ({o.customer_phone})
          </div>

          <div className="flex items-center justify-between border-t border-line pt-2 text-xs">
            <span>Total: <strong className="tabular-nums text-ink">{formatCurrency(o.total_amount)}</strong></span>
            <span>
              Balance:{' '}
              <strong className={`tabular-nums ${o.balance_due > 0 ? 'text-danger-text' : 'text-success-text'}`}>
                {formatCurrency(o.balance_due)}
              </strong>
            </span>
          </div>
        </div>

        <div className="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
          <div className="flex gap-1">
            <Button variant="secondary" size="sm" onClick={() => openEdit(o)} title="Edit Order">
              <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
            </Button>
            <Button variant="secondary" size="sm" onClick={() => setKotOrder(o)} title="Print Kitchen Ticket">
              <Printer className="h-3.5 w-3.5" aria-hidden="true" />
            </Button>
          </div>
          {next && (
            <Button size="sm" onClick={() => advanceStatus(o, next.status)}>
              <CheckCircle2 className="h-3.5 w-3.5" aria-hidden="true" />
              <span>{next.label}</span>
            </Button>
          )}
        </div>
      </Card>
    );
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl font-bold text-ink">Custom Cake Pre-Orders &amp; Kitchen Schedule</h1>
          <p className="text-sm text-muted">Track celebration cakes from counter or website booking through baking, decorating, and pickup.</p>
        </div>
        <Button onClick={openCreate}>
          <Plus className="h-4 w-4" aria-hidden="true" />
          <span>New Cake Order</span>
        </Button>
      </div>

      {schedule && (
        <div className="grid grid-cols-2 gap-4 sm:grid-cols-4">
          <Card className="p-4">
            <div className="text-xs font-medium text-muted">Due Today</div>
            <div className="mt-1 text-2xl font-bold tabular-nums text-primary">{schedule.today.length}</div>
          </Card>
          <Card className="p-4">
            <div className="text-xs font-medium text-muted">Due Tomorrow</div>
            <div className="mt-1 text-2xl font-bold tabular-nums text-ink">{schedule.tomorrow.length}</div>
          </Card>
          <Card className="p-4">
            <div className="text-xs font-medium text-muted">In Kitchen (Baking / Decorating)</div>
            <div className="mt-1 text-2xl font-bold tabular-nums text-ink">
              {(schedule.counts.baking || 0) + (schedule.counts.decorating || 0)}
            </div>
          </Card>
          <Card className="p-4">
            <div className="text-xs font-medium text-muted">Pending Balance Due</div>
            <div className="mt-1 text-2xl font-bold tabular-nums text-ink">
              {formatCurrency(schedule.pending_balance_due)}
            </div>
          </Card>
        </div>
      )}

      <div className="flex gap-2">
        <Button variant={tab === 'schedule' ? 'primary' : 'secondary'} size="sm" onClick={() => setTab('schedule')}>
          <Calendar className="h-4 w-4" aria-hidden="true" />
          <span>Kitchen Schedule</span>
        </Button>
        <Button variant={tab === 'all' ? 'primary' : 'secondary'} size="sm" onClick={() => setTab('all')}>
          <Cake className="h-4 w-4" aria-hidden="true" />
          <span>All Cake Orders ({orders.length})</span>
        </Button>
      </div>

      {loading ? (
        <div className="py-12 text-center text-sm text-muted">Loading cake schedule...</div>
      ) : tab === 'schedule' && schedule ? (
        <div className="space-y-8">
          <section className="space-y-3">
            <h2 className="font-display text-lg font-bold text-ink">Today&apos;s Bakes ({formatDate(schedule.today_date)})</h2>
            {schedule.today.length === 0 ? (
              <EmptyState title="No cakes due today" description="New orders scheduled for today will appear here." />
            ) : (
              <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                {schedule.today.map(renderOrderCard)}
              </div>
            )}
          </section>

          <section className="space-y-3">
            <h2 className="font-display text-lg font-bold text-ink">Tomorrow ({formatDate(schedule.tomorrow_date)})</h2>
            {schedule.tomorrow.length === 0 ? (
              <p className="text-sm text-muted">No cakes scheduled for tomorrow.</p>
            ) : (
              <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                {schedule.tomorrow.map(renderOrderCard)}
              </div>
            )}
          </section>

          {schedule.upcoming.length > 0 && (
            <section className="space-y-3">
              <h2 className="font-display text-lg font-bold text-ink">Upcoming Pre-Orders</h2>
              <div className="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                {schedule.upcoming.map(renderOrderCard)}
              </div>
            </section>
          )}
        </div>
      ) : (
        <div className="space-y-4">
          <Card className="p-4">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
              <div className="relative">
                <Search className="pointer-events-none absolute top-3 left-3 h-4 w-4 text-muted" aria-hidden="true" />
                <input
                  type="search"
                  value={search}
                  onChange={(e) => setSearch(e.target.value)}
                  placeholder="Search order #, customer, phone, or flavor..."
                  className="min-h-10 w-full rounded-md border border-line bg-surface py-2 pr-3 pl-9 text-sm text-ink"
                />
              </div>
              <Dropdown
                value={statusFilter}
                onChange={setStatusFilter}
                options={[
                  { value: '', label: 'All Statuses' },
                  { value: 'pending', label: 'Pending' },
                  { value: 'confirmed', label: 'Confirmed' },
                  { value: 'baking', label: 'Baking' },
                  { value: 'decorating', label: 'Decorating' },
                  { value: 'ready', label: 'Ready' },
                  { value: 'delivered', label: 'Delivered' },
                  { value: 'cancelled', label: 'Cancelled' },
                ]}
              />
            </div>
          </Card>

          <Card className="overflow-hidden">
            <div className="overflow-x-auto">
              <table className="w-full text-left text-sm">
                <thead>
                  <tr className="border-b border-line bg-canvas text-xs text-muted">
                    <th className="px-4 py-3 font-semibold">Order</th>
                    <th className="px-4 py-3 font-semibold">Customer</th>
                    <th className="px-4 py-3 font-semibold">Cake Details</th>
                    <th className="px-4 py-3 font-semibold">Pickup</th>
                    <th className="px-4 py-3 text-right font-semibold">Balance</th>
                    <th className="px-4 py-3 font-semibold">Status</th>
                    <th className="px-4 py-3 text-right font-semibold">Actions</th>
                  </tr>
                </thead>
                <tbody>
                  {orders.map((o) => (
                    <tr key={o.id} className="border-b border-line last:border-0">
                      <td className="px-4 py-3 font-semibold text-ink">{o.order_number}</td>
                      <td className="px-4 py-3">
                        <div className="font-medium text-ink">{o.customer_name}</div>
                        <div className="text-xs text-muted">{o.customer_phone}</div>
                      </td>
                      <td className="px-4 py-3">
                        <div className="font-medium text-ink">{o.flavor}</div>
                        <div className="text-xs text-muted">{o.weight_kg} kg | {o.eggless ? 'Eggless' : 'With Egg'}</div>
                      </td>
                      <td className="px-4 py-3 text-xs text-muted">{formatDate(o.pickup_date)} {o.pickup_time}</td>
                      <td className="px-4 py-3 text-right font-semibold tabular-nums text-ink">{formatCurrency(o.balance_due)}</td>
                      <td className="px-4 py-3"><Badge tone={statusTone(o.status)}>{o.status}</Badge></td>
                      <td className="px-4 py-3 text-right">
                        <div className="inline-flex gap-1.5">
                          <Button variant="secondary" size="sm" onClick={() => openEdit(o)}>Edit</Button>
                          <Button variant="ghost" size="sm" onClick={() => setKotOrder(o)} aria-label="Print Ticket">
                            <Printer className="h-3.5 w-3.5" aria-hidden="true" />
                          </Button>
                        </div>
                      </td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
          </Card>
        </div>
      )}

      {/* Create / Edit Modal */}
      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? `Edit ${editing.order_number}` : 'New Custom Cake Order'}
        size="lg"
        footer={
          <>
            <Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button>
            <Button type="submit" form="cake-order-form" loading={saving}>Save Cake Order</Button>
          </>
        }
      >
        <form id="cake-order-form" onSubmit={handleSave} className="space-y-4">
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <Input label="Customer Name" required value={customerName} onChange={(e) => setCustomerName(e.target.value)} />
            <Input label="Phone Number" required value={customerPhone} onChange={(e) => setCustomerPhone(e.target.value)} />
            <Input label="Email (optional)" type="email" value={customerEmail} onChange={(e) => setCustomerEmail(e.target.value)} />
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <Input label="Cake Flavor" required value={flavor} onChange={(e) => setFlavor(e.target.value)} />
            <Input label="Weight (Kg)" type="number" step="0.25" min="0.25" required value={weightKg} onChange={(e) => setWeightKg(e.target.value)} />
            <Input label="Tiers" type="number" min="1" max="5" value={tiers} onChange={(e) => setTiers(e.target.value)} />
          </div>

          <Input label="Message on Cake" value={messageOnCake} onChange={(e) => setMessageOnCake(e.target.value)} placeholder="e.g., Happy Birthday Aarav!" />
          <Textarea label="Design & Decoration Notes" value={designNotes} onChange={(e) => setDesignNotes(e.target.value)} />

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <Input label="Pickup / Delivery Date" type="date" required value={pickupDate} onChange={(e) => setPickupDate(e.target.value)} />
            <Input label="Time" type="time" required value={pickupTime} onChange={(e) => setPickupTime(e.target.value)} />
            <Dropdown
              label="Fulfillment"
              value={deliveryType}
              onChange={(v) => setDeliveryType(v as 'pickup' | 'delivery')}
              options={[
                { value: 'pickup', label: 'Store Pickup' },
                { value: 'delivery', label: 'Local Delivery' },
              ]}
            />
          </div>

          {deliveryType === 'delivery' && (
            <Input label="Delivery Address" value={deliveryAddress} onChange={(e) => setDeliveryAddress(e.target.value)} />
          )}

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <Input label="Total Amount (INR)" type="number" step="0.01" min="0" required value={totalAmount} onChange={(e) => setTotalAmount(e.target.value)} />
            <Input label="Advance Deposit (INR)" type="number" step="0.01" min="0" value={advancePaid} onChange={(e) => setAdvancePaid(e.target.value)} />
            <Dropdown
              label="Deposit Method"
              value={advanceMethod}
              onChange={setAdvanceMethod}
              options={[
                { value: 'upi', label: 'UPI' },
                { value: 'cash', label: 'Cash' },
                { value: 'card', label: 'Card' },
                { value: 'other', label: 'Other' },
              ]}
            />
          </div>

          <div className="flex flex-wrap items-center justify-between gap-4 rounded-lg border border-line bg-canvas p-3">
            <label className="flex items-center gap-2 text-sm text-ink">
              <input type="checkbox" checked={eggless} onChange={(e) => setEggless(e.target.checked)} />
              <span>100% Eggless Cake</span>
            </label>
            <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-line bg-surface px-3 py-1.5 text-xs font-medium text-ink hover:bg-subtle">
              <Upload className="h-4 w-4" aria-hidden="true" />
              <span>{uploading ? 'Uploading...' : refImg ? 'Replace Reference Photo' : 'Upload Reference Photo'}</span>
              <input type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={handleUploadRef} />
            </label>
          </div>
        </form>
      </Modal>

      {/* Balance Settlement Modal */}
      <Modal
        open={Boolean(deliverTarget)}
        onClose={() => setDeliverTarget(null)}
        title={`Deliver ${deliverTarget?.order_number ?? ''}`}
        subtitle={`Remaining balance to collect: ${formatCurrency(deliverTarget?.balance_due)}`}
        size="sm"
        footer={
          <>
            <Button variant="secondary" onClick={() => setDeliverTarget(null)}>Cancel</Button>
            <Button onClick={confirmDeliver} loading={saving}>Collect Balance &amp; Deliver</Button>
          </>
        }
      >
        <Dropdown
          label="Balance Payment Method"
          value={finalPayMethod}
          onChange={setFinalPayMethod}
          options={[
            { value: 'cash', label: 'Cash' },
            { value: 'upi', label: 'UPI' },
            { value: 'card', label: 'Card' },
            { value: 'other', label: 'Other' },
          ]}
        />
      </Modal>

      {/* Printable Kitchen Order Ticket */}
      <Modal
        open={Boolean(kotOrder)}
        onClose={() => setKotOrder(null)}
        title={kotOrder ? `Kitchen Ticket: ${kotOrder.order_number}` : ''}
        size="sm"
        footer={
          <Button onClick={() => window.print()}>
            <Printer className="h-4 w-4" aria-hidden="true" />
            <span>Print Kitchen Ticket</span>
          </Button>
        }
      >
        {kotOrder && (
          <div className="print-area space-y-2 rounded-lg border border-line bg-surface p-4 font-mono text-xs text-ink">
            <div className="border-b border-dashed border-line pb-2 text-center">
              <div className="text-sm font-bold">KITCHEN CAKE TICKET</div>
              <div className="font-bold">{kotOrder.order_number}</div>
            </div>
            <div><strong>Due:</strong> {formatDate(kotOrder.pickup_date)} at {kotOrder.pickup_time} ({kotOrder.delivery_type.toUpperCase()})</div>
            <div><strong>Flavor:</strong> {kotOrder.flavor}</div>
            <div><strong>Spec:</strong> {kotOrder.weight_kg} kg | {kotOrder.tiers} tier(s) | {kotOrder.eggless ? 'EGGLESS' : 'WITH EGG'}</div>
            {kotOrder.message_on_cake && <div><strong>Message:</strong> &quot;{kotOrder.message_on_cake}&quot;</div>}
            {kotOrder.design_notes && <div><strong>Notes:</strong> {kotOrder.design_notes}</div>}
            <div className="border-t border-dashed border-line pt-2">
              <div><strong>Customer:</strong> {kotOrder.customer_name} ({kotOrder.customer_phone})</div>
              <div><strong>Balance Due:</strong> {formatCurrency(kotOrder.balance_due)}</div>
            </div>
          </div>
        )}
      </Modal>
    </div>
  );
}
