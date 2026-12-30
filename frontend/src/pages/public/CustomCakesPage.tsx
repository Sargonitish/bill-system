import React, { useState } from 'react';
import { Cake, CheckCircle2 } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import { useToast } from '../../context/ToastContext';
import { Badge, Card } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input, Textarea } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';

export function CustomCakesPage() {
  const { notify } = useToast();
  const [customerName, setCustomerName] = useState('');
  const [customerPhone, setCustomerPhone] = useState('');
  const [customerEmail, setCustomerEmail] = useState('');
  const [flavor, setFlavor] = useState('Belgian Dark Chocolate Truffle');
  const [weightKg, setWeightKg] = useState('1');
  const [tiers, setTiers] = useState('1');
  const [eggless, setEggless] = useState(false);
  const [messageOnCake, setMessageOnCake] = useState('');
  const [designNotes, setDesignNotes] = useState('');
  const [pickupDate, setPickupDate] = useState(new Date(Date.now() + 2 * 86400000).toISOString().slice(0, 10));
  const [pickupTime, setPickupTime] = useState('17:00');
  const [submitting, setSubmitting] = useState(false);
  const [submittedOrderNo, setSubmittedOrderNo] = useState('');

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setSubmitting(true);
    try {
      const res = await api.post<{ order_number: string }>('/public/cake-orders', {
        customer_name: customerName,
        customer_phone: customerPhone,
        customer_email: customerEmail || undefined,
        flavor,
        weight_kg: Number(weightKg),
        tiers: Number(tiers),
        eggless,
        message_on_cake: messageOnCake,
        design_notes: designNotes,
        pickup_date: pickupDate,
        pickup_time: pickupTime,
      });
      setSubmittedOrderNo(res.order_number);
      notify(`Cake request ${res.order_number} submitted.`);
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Unable to submit request.', 'error');
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="mx-auto max-w-4xl space-y-8 px-4 py-12 sm:px-6">
      <div className="space-y-2">
        <Badge tone="primary">Custom Celebration Cakes</Badge>
        <h1 className="font-display text-4xl font-bold text-ink">Pre-Order a Custom Cake</h1>
        <p className="max-w-2xl text-sm text-muted">
          Tell our bakers your flavor, weight, inscription, and pickup time. No online payment required: we confirm pricing and take an in-store deposit once reviewed.
        </p>
      </div>

      {submittedOrderNo ? (
        <Card className="p-8 text-center">
          <CheckCircle2 className="mx-auto h-10 w-10 text-success-text" aria-hidden="true" />
          <h2 className="mt-3 font-display text-2xl font-bold text-ink">Request Received ({submittedOrderNo})</h2>
          <p className="mt-2 text-sm text-muted">
            Thank you. Our bakery counter has added your request to the kitchen queue and will call you shortly to confirm details.
          </p>
          <div className="mt-6">
            <Button onClick={() => setSubmittedOrderNo('')}>Submit Another Request</Button>
          </div>
        </Card>
      ) : (
        <Card className="p-6 sm:p-8">
          <form onSubmit={handleSubmit} className="space-y-5">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <Input label="Your Name" required value={customerName} onChange={(e) => setCustomerName(e.target.value)} />
              <Input label="Phone Number" required value={customerPhone} onChange={(e) => setCustomerPhone(e.target.value)} />
              <Input label="Email (optional)" type="email" value={customerEmail} onChange={(e) => setCustomerEmail(e.target.value)} />
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <Dropdown
                label="Preferred Flavor"
                value={flavor}
                onChange={setFlavor}
                options={[
                  { value: 'Belgian Dark Chocolate Truffle', label: 'Belgian Dark Chocolate Truffle' },
                  { value: 'Red Velvet Cream Cheese', label: 'Red Velvet Cream Cheese' },
                  { value: 'Vanilla Bean & Fresh Berry', label: 'Vanilla Bean & Fresh Berry' },
                  { value: 'Salted Caramel Hazelnut', label: 'Salted Caramel Hazelnut' },
                  { value: 'Classic Pineapple Gateau', label: 'Classic Pineapple Gateau' },
                ]}
              />
              <Dropdown
                label="Weight"
                value={weightKg}
                onChange={setWeightKg}
                options={[
                  { value: '0.5', label: '0.5 Kg (4-6 servings)' },
                  { value: '1', label: '1.0 Kg (8-12 servings)' },
                  { value: '1.5', label: '1.5 Kg (14-18 servings)' },
                  { value: '2', label: '2.0 Kg (20-25 servings)' },
                  { value: '3', label: '3.0 Kg (30+ servings)' },
                ]}
              />
              <Dropdown
                label="Tiers"
                value={tiers}
                onChange={setTiers}
                options={[
                  { value: '1', label: 'Single Tier' },
                  { value: '2', label: 'Two Tiers' },
                  { value: '3', label: 'Three Tiers' },
                ]}
              />
            </div>

            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Input label="Pickup Date" type="date" required value={pickupDate} onChange={(e) => setPickupDate(e.target.value)} />
              <Input label="Preferred Pickup Time" type="time" required value={pickupTime} onChange={(e) => setPickupTime(e.target.value)} />
            </div>

            <Input label="Message Written on Cake" value={messageOnCake} onChange={(e) => setMessageOnCake(e.target.value)} placeholder="e.g., Happy Birthday!" />
            <Textarea label="Design Theme / Special Notes" value={designNotes} onChange={(e) => setDesignNotes(e.target.value)} placeholder="Colors, floral accents, allergy notes..." />

            <label className="flex items-center gap-2 text-sm text-ink">
              <input type="checkbox" checked={eggless} onChange={(e) => setEggless(e.target.checked)} />
              <span>Make this cake 100% eggless</span>
            </label>

            <Button type="submit" size="lg" loading={submitting}>
              <Cake className="h-4 w-4" aria-hidden="true" />
              <span>Submit Custom Cake Request</span>
            </Button>
          </form>
        </Card>
      )}
    </div>
  );
}
