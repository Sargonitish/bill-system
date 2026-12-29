import React, { useCallback, useEffect, useState } from 'react';
import { Pencil, Plus, Trash2, Upload } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import type { Category } from '../../lib/types';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, ConfirmDialog, EmptyState, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input, Textarea } from '../../components/ui/Input';

export function CategoriesPage() {
  const { notify } = useToast();
  const [categories, setCategories] = useState<Category[]>([]);
  const [loading, setLoading] = useState(true);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<Category | null>(null);
  const [deleteTarget, setDeleteTarget] = useState<Category | null>(null);
  const [saving, setSaving] = useState(false);
  const [uploading, setUploading] = useState(false);

  const [name, setName] = useState('');
  const [description, setDescription] = useState('');
  const [sortOrder, setSortOrder] = useState('0');
  const [imagePath, setImagePath] = useState('');
  const [isActive, setIsActive] = useState(true);

  const load = useCallback(async () => {
    setLoading(true);
    try {
      const data = await api.get<Category[]>('/categories');
      setCategories(data);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const openCreate = () => {
    setEditing(null);
    setName('');
    setDescription('');
    setSortOrder(String(categories.length + 1));
    setImagePath('');
    setIsActive(true);
    setModalOpen(true);
  };

  const openEdit = (cat: Category) => {
    setEditing(cat);
    setName(cat.name);
    setDescription(cat.description || '');
    setSortOrder(String(cat.sort_order));
    setImagePath(cat.image_path || '');
    setIsActive(cat.is_active);
    setModalOpen(true);
  };

  const handleImageUpload = async (e: React.ChangeEvent<HTMLInputElement>) => {
    const file = e.target.files?.[0];
    if (!file) return;
    setUploading(true);
    try {
      const fd = new FormData();
      fd.append('image', file);
      fd.append('folder', 'categories');
      const res = await api.upload<{ image_path: string }>('/uploads', fd);
      setImagePath(res.image_path);
      notify('Category image uploaded.');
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
        description,
        sort_order: Number(sortOrder) || 0,
        image_path: imagePath || null,
        is_active: isActive,
      };
      if (editing) {
        await api.put(`/categories/${editing.id}`, payload);
        notify('Category updated.');
      } else {
        await api.post('/categories', payload);
        notify('Category created.');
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
      await api.del(`/categories/${deleteTarget.id}`);
      notify('Category deleted.');
      setDeleteTarget(null);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Cannot delete category.', 'error');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl font-bold text-ink">Product Categories</h1>
          <p className="text-sm text-muted">Organize bakery products for both POS billing and the public website.</p>
        </div>
        <Button onClick={openCreate}>
          <Plus className="h-4 w-4" aria-hidden="true" />
          <span>Add Category</span>
        </Button>
      </div>

      {loading ? (
        <div className="py-12 text-center text-sm text-muted">Loading categories...</div>
      ) : categories.length === 0 ? (
        <EmptyState title="No categories yet" description="Create your first bakery category to start organizing products." />
      ) : (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {categories.map((cat) => (
            <Card key={cat.id} className="overflow-hidden">
              {cat.image_path && (
                <img src={cat.image_path} alt={cat.name} className="h-40 w-full object-cover" />
              )}
              <div className="p-4">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <h2 className="text-base font-semibold text-ink">{cat.name}</h2>
                    <p className="text-xs text-muted">{cat.product_count ?? 0} products</p>
                  </div>
                  <Badge tone={cat.is_active ? 'success' : 'neutral'}>
                    {cat.is_active ? 'Active' : 'Hidden'}
                  </Badge>
                </div>
                {cat.description && <p className="mt-2 line-clamp-2 text-xs text-muted">{cat.description}</p>}
                <div className="mt-4 flex justify-end gap-2 border-t border-line pt-3">
                  <Button variant="secondary" size="sm" onClick={() => openEdit(cat)}>
                    <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                    <span>Edit</span>
                  </Button>
                  <Button variant="ghost" size="sm" onClick={() => setDeleteTarget(cat)} aria-label={`Delete ${cat.name}`}>
                    <Trash2 className="h-3.5 w-3.5 text-danger-text" aria-hidden="true" />
                  </Button>
                </div>
              </div>
            </Card>
          ))}
        </div>
      )}

      <Modal
        open={modalOpen}
        onClose={() => setModalOpen(false)}
        title={editing ? 'Edit Category' : 'Add Product Category'}
        footer={
          <>
            <Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button>
            <Button type="submit" form="cat-form" loading={saving}>
              {editing ? 'Save Changes' : 'Create Category'}
            </Button>
          </>
        }
      >
        <form id="cat-form" onSubmit={handleSave} className="space-y-4">
          <Input label="Category Name" required value={name} onChange={(e) => setName(e.target.value)} />
          <Textarea label="Description" value={description} onChange={(e) => setDescription(e.target.value)} />
          <Input label="Display Order" type="number" value={sortOrder} onChange={(e) => setSortOrder(e.target.value)} />

          <div className="space-y-2">
            <label className="text-sm font-medium text-ink">Category Image</label>
            <div className="flex items-center gap-3">
              {imagePath && <img src={imagePath} alt="Preview" className="h-14 w-20 rounded-md object-cover border border-line" />}
              <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-line bg-surface px-3 py-2 text-xs font-medium text-ink hover:bg-subtle">
                <Upload className="h-4 w-4" aria-hidden="true" />
                <span>{uploading ? 'Uploading...' : 'Upload Image'}</span>
                <input type="file" accept="image/jpeg,image/png,image/webp" className="hidden" onChange={handleImageUpload} />
              </label>
            </div>
          </div>

          <label className="flex items-center gap-2 text-sm text-ink">
            <input type="checkbox" checked={isActive} onChange={(e) => setIsActive(e.target.checked)} />
            <span>Visible on public storefront and POS</span>
          </label>
        </form>
      </Modal>

      <ConfirmDialog
        open={Boolean(deleteTarget)}
        onClose={() => setDeleteTarget(null)}
        onConfirm={handleDelete}
        title="Delete Category"
        message={`Delete "${deleteTarget?.name}"? Categories with active products cannot be deleted.`}
        confirmLabel="Delete"
        destructive
        loading={saving}
      />
    </div>
  );
}
