import React, { useCallback, useEffect, useState } from 'react';
import { Pencil, Plus, Search, Trash2, Upload } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import type { Category, Product } from '../../lib/types';
import { formatCurrency, formatNumber, UNIT_LABELS } from '../../lib/format';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, ConfirmDialog, EmptyState, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input, Textarea } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';

const UNIT_OPTIONS = Object.entries(UNIT_LABELS).map(([value, label]) => ({ value, label }));

export function ProductsPage() {
  const { notify } = useToast();
  const [products, setProducts] = useState<Product[]>([]);
  const [categories, setCategories] = useState<Category[]>([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [filterCat, setFilterCat] = useState('');
  const [filterStock, setFilterStock] = useState('');

  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Product | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Product | null>(null);
  const [saving, setSaving] = useState(false);
  const [uploading, setUploading] = useState(false);

  const [name, setName] = useState('');
  const [sku, setSku] = useState('');
  const [categoryId, setCategoryId] = useState('');
  const [description, setDescription] = useState('');
  const [sellingPrice, setSellingPrice] = useState('');
  const [purchaseCost, setPurchaseCost] = useState('');
  const [unit, setUnit] = useState<Product['unit']>('piece');
  const [initialQty, setInitialQty] = useState('10');
  const [minStock, setMinStock] = useState('5');
  const [status, setStatus] = useState<'active' | 'inactive'>('active');
  const [isAvailable, setIsAvailable] = useState(true);
  const [isFeatured, setIsFeatured] = useState(false);
  const [isPopular, setIsPopular] = useState(false);
  const [imagePath, setImagePath] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const qs = new URLSearchParams();
      if (search.trim()) qs.set('search', search.trim());
      if (filterCat) qs.set('category_id', filterCat);
      if (filterStock) qs.set('stock_status', filterStock);
      const [prods, cats] = await Promise.all([
        api.get<Product[]>(`/products${qs.toString() ? `?${qs.toString()}` : ''}`),
        api.get<Category[]>('/categories'),
      ]);
      setProducts(prods);
      setCategories(cats);
    } finally {
      setLoading(false);
    }
  }, [search, filterCat, filterStock]);

  useEffect(() => {
    void load();
  }, [load]);

  const openCreate = () => {
    setEditing(null);
    setName('');
    setSku('');
    setCategoryId(categories[0] ? String(categories[0].id) : '');
    setDescription('');
    setSellingPrice('');
    setPurchaseCost('');
    setUnit('piece');
    setInitialQty('10');
    setMinStock('5');
    setStatus('active');
    setIsAvailable(true);
    setIsFeatured(false);
    setIsPopular(false);
    setImagePath('');
    setModalOpen(true);
  };

  const openEdit = (p: Product) => {
    setEditing(p);
    setName(p.name);
    setSku(p.sku);
    setCategoryId(String(p.category_id));
    setDescription(p.description || '');
    setSellingPrice(String(p.selling_price));
    setPurchaseCost(String(p.purchase_cost ?? 0));
    setUnit(p.unit);
    setInitialQty(String(p.available_quantity ?? 0));
    setMinStock(String(p.min_stock_level ?? 5));
    setStatus(p.status ?? 'active');
    setIsAvailable(p.is_available);
    setIsFeatured(p.is_featured);
    setIsPopular(p.is_popular);
    setImagePath(p.primary_image || '');
    setModalOpen(true);
  };

  const handleUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setUploading(true);
    try {
      const fd = new FormData();
      fd.append('image', file);
      if (editing) {
        fd.append('is_primary', '1');
        const res = await api.upload<{ image_path: string }>(`/products/${editing.id}/images`, fd);
        setImagePath(res.image_path);
        notify('Product image updated.');
        await load();
      } else {
        fd.append('folder', 'products');
        const res = await api.upload<{ image_path: string }>('/uploads', fd);
        setImagePath(res.image_path);
        notify('Product image uploaded.');
      }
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
        name,
        sku: sku.trim() || undefined,
        category_id: Number(categoryId),
        description,
        selling_price: Number(sellingPrice),
        purchase_cost: Number(purchaseCost || 0),
        unit,
        initial_quantity: Number(initialQty || 0),
        min_stock_level: Number(minStock || 0),
        status,
        is_available: isAvailable,
        is_featured: isFeatured,
        is_popular: isPopular,
        image_path: imagePath || undefined,
      };
      if (editing) {
        await api.put(`/products/${editing.id}`, payload);
        notify('Product updated.');
      } else {
        await api.post('/products', payload);
        notify('Product added to catalog.');
      }
      setModalOpen(false);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Could not save product.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const toggleStatus = async (p: Product, field: 'status' | 'is_available') => {
    try {
      const body =
        field === 'status'
          ? { status: p.status === 'active' ? 'inactive' : 'active' }
          : { is_available: !p.is_available };
      await api.patch(`/products/${p.id}/status`, body);
      notify('Product updated.');
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Update failed.', 'error');
    }
  };

  const handleDelete = async () => {
    if (!deleteTarget) return;
    setSaving(true);
    try {
      await api.del(`/products/${deleteTarget.id}`);
      notify('Product archived from catalog.');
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
          <h1 className="font-display text-2xl font-bold text-ink">Product Management</h1>
          <p className="text-sm text-muted">Manage bakery items, pricing, purchase costs, units, and availability.</p>
        </div>
        <Button onClick={openCreate}>
          <Plus className="h-4 w-4" aria-hidden="true" />
          <span>Add Product</span>
        </Button>
      </div>

      <Card className="p-4">
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
          <div className="relative">
            <Search className="pointer-events-none absolute top-3 left-3 h-4 w-4 text-muted" aria-hidden="true" />
            <input
              type="search"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              placeholder="Search by name, SKU, or category..."
              className="min-h-10 w-full rounded-md border border-line bg-surface py-2 pr-3 pl-9 text-sm text-ink"
            />
          </div>
          <Dropdown
            value={filterCat}
            onChange={setFilterCat}
            options={[
              { value: '', label: 'All Categories' },
              ...categories.map((c) => ({ value: String(c.id), label: c.name })),
            ]}
          />
          <Dropdown
            value={filterStock}
            onChange={setFilterStock}
            options={[
              { value: '', label: 'All Stock Levels' },
              { value: 'in', label: 'In Stock' },
              { value: 'low', label: 'Low Stock' },
              { value: 'out', label: 'Out of Stock' },
            ]}
          />
        </div>
      </Card>

      {loading ? (
        <div className="py-12 text-center text-sm text-muted">Loading products...</div>
      ) : products.length === 0 ? (
        <EmptyState title="No products match your filter" description="Adjust your search or add a new bakery item." />
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-line bg-canvas text-xs text-muted">
                  <th className="px-4 py-3 font-semibold">Product</th>
                  <th className="px-4 py-3 font-semibold">Category</th>
                  <th className="px-4 py-3 text-right font-semibold">Selling Price</th>
                  <th className="px-4 py-3 text-right font-semibold">Cost</th>
                  <th className="px-4 py-3 text-right font-semibold">Stock</th>
                  <th className="px-4 py-3 font-semibold">Status</th>
                  <th className="px-4 py-3 text-right font-semibold">Actions</th>
                </tr>
              </thead>
              <tbody>
                {products.map((p) => (
                  <tr key={p.id} className="border-b border-line last:border-0 hover:bg-canvas/60">
                    <td className="px-4 py-3">
                      <div className="flex items-center gap-3">
                        {p.primary_image ? (
                          <img src={p.primary_image} alt={p.name} className="h-10 w-10 rounded-lg object-cover border border-line" />
                        ) : (
                          <div className="flex h-10 w-10 items-center justify-center rounded-lg bg-subtle text-xs font-semibold text-muted">
                            {p.sku.slice(0, 3)}
                          </div>
                        )}
                        <div>
                          <div className="font-semibold text-ink">{p.name}</div>
                          <div className="text-xs text-muted">
                            {p.sku} | {UNIT_LABELS[p.unit] || p.unit}
                          </div>
                        </div>
                      </div>
                    </td>
                    <td className="px-4 py-3 text-xs text-muted">{p.category_name}</td>
                    <td className="px-4 py-3 text-right font-semibold tabular-nums text-ink">
                      {formatCurrency(p.selling_price)}
                    </td>
                    <td className="px-4 py-3 text-right text-xs tabular-nums text-muted">
                      {formatCurrency(p.purchase_cost)}
                    </td>
                    <td className="px-4 py-3 text-right">
                      <Badge
                        tone={
                          p.stock_state === 'out_of_stock'
                            ? 'danger'
                            : p.stock_state === 'low_stock'
                              ? 'warning'
                              : 'success'
                        }
                      >
                        {formatNumber(p.available_quantity)} {p.unit}
                      </Badge>
                    </td>
                    <td className="px-4 py-3">
                      <div className="flex flex-wrap gap-1.5">
                        <button type="button" onClick={() => toggleStatus(p, 'status')} className="cursor-pointer">
                          <Badge tone={p.status === 'active' ? 'success' : 'neutral'}>
                            {p.status === 'active' ? 'Active' : 'Disabled'}
                          </Badge>
                        </button>
                        <button type="button" onClick={() => toggleStatus(p, 'is_available')} className="cursor-pointer">
                          <Badge tone={p.is_available ? 'primary' : 'neutral'}>
                            {p.is_available ? 'Available' : 'Unavailable'}
                          </Badge>
                        </button>
                      </div>
                    </td>
                    <td className="px-4 py-3 text-right">
                      <div className="inline-flex gap-1.5">
                        <Button variant="secondary" size="sm" onClick={() => openEdit(p)}>
                          <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                          <span>Edit</span>
                        </Button>
                        <Button variant="ghost" size="sm" onClick={() => setDeleteTarget(p)} aria-label={`Delete ${p.name}`}>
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
        title={editing ? `Edit ${editing.name}` : 'Add New Product'}
        size="lg"
        footer={
          <>
            <Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button>
            <Button type="submit" form="product-form" loading={saving}>
              {editing ? 'Save Product' : 'Create Product'}
            </Button>
          </>
        }
      >
        <form id="product-form" onSubmit={handleSave} className="space-y-4">
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Input label="Product Name" required value={name} onChange={(e) => setName(e.target.value)} />
            <Input label="SKU / Code (auto if blank)" value={sku} onChange={(e) => setSku(e.target.value)} />
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Dropdown
              label="Category"
              value={categoryId}
              onChange={setCategoryId}
              options={categories.map((c) => ({ value: String(c.id), label: c.name }))}
            />
            <Dropdown
              label="Unit of Measurement"
              value={unit}
              onChange={(v) => setUnit(v as Product['unit'])}
              options={UNIT_OPTIONS}
            />
          </div>

          <div className="grid grid-cols-1 gap-4 sm:grid-cols-4">
            <Input label="Selling Price (INR)" type="number" step="0.01" min="0" required value={sellingPrice} onChange={(e) => setSellingPrice(e.target.value)} />
            <Input label="Purchase Cost (INR)" type="number" step="0.01" min="0" value={purchaseCost} onChange={(e) => setPurchaseCost(e.target.value)} />
            {!editing && (
              <Input label="Opening Stock" type="number" step="0.001" min="0" value={initialQty} onChange={(e) => setInitialQty(e.target.value)} />
            )}
            <Input label="Min Stock Alert" type="number" step="0.001" min="0" value={minStock} onChange={(e) => setMinStock(e.target.value)} />
          </div>

          <Textarea label="Product Description" value={description} onChange={(e) => setDescription(e.target.value)} />

          <div className="space-y-2">
            <label className="text-sm font-medium text-ink">Product Image</label>
            <div className="flex items-center gap-3">
              {imagePath && <img src={imagePath} alt="Product preview" className="h-16 w-16 rounded-lg object-cover border border-line" />}
              <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-line bg-surface px-3 py-2 text-xs font-medium text-ink hover:bg-subtle">
                <Upload className="h-4 w-4" aria-hidden="true" />
                <span>{uploading ? 'Uploading...' : 'Upload Image'}</span>
                <input type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={handleUpload} />
              </label>
            </div>
          </div>

          <div className="grid grid-cols-2 gap-3 rounded-lg border border-line bg-canvas p-3 text-sm sm:grid-cols-4">
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={status === 'active'} onChange={(e) => setStatus(e.target.checked ? 'active' : 'inactive')} />
              <span>Active</span>
            </label>
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={isAvailable} onChange={(e) => setIsAvailable(e.target.checked)} />
              <span>Available</span>
            </label>
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={isFeatured} onChange={(e) => setIsFeatured(e.target.checked)} />
              <span>Featured</span>
            </label>
            <label className="flex items-center gap-2">
              <input type="checkbox" checked={isPopular} onChange={(e) => setIsPopular(e.target.checked)} />
              <span>Popular</span>
            </label>
          </div>
        </form>
      </Modal>

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        onClose={() => setDeleteTarget(null)}
        onConfirm={handleDelete}
        title="Archive Product"
        message={`Archive "${deleteTarget?.name}"? Historical invoices will remain intact.`}
        confirmLabel="Archive"
        destructive
        loading={saving}
      />
    </div>
  );
}
