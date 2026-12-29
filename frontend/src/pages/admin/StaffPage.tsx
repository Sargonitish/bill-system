import React, { useCallback, useEffect, useState } from 'react';
import { KeyRound, Pencil, Plus, Power } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import type { User } from '../../lib/types';
import { formatDateTime } from '../../lib/format';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';

export function StaffPage() {
  const { notify } = useToast();
  const [staff, setStaff] = useState<User[]>([]);
  const [loading, setLoading] = useState(true);
  const [modalOpen, setModalOpen] = useState(false);
  const [editing, setEditing] = useState<User | null>(null);
  const [resetTarget, setResetTarget] = useState<User | null>(null);
  const [saving, setSaving] = useState(false);

  const [fullName, setFullName] = useState('');
  const [email, setEmail] = useState('');
  const [phone, setPhone] = useState('');
  const [role, setRole] = useState<'super_admin' | 'cashier'>('cashier');
  const [password, setPassword] = useState('');
  const [canViewAll, setCanViewAll] = useState(false);
  const [newPassword, setNewPassword] = useState('');

  const load = useCallback(async () => {
    setLoading(true);
    try {
      setStaff(await api.get<User[]>('/staff'));
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const openCreate = () => {
    setEditing(null);
    setFullName('');
    setEmail('');
    setPhone('');
    setRole('cashier');
    setPassword('');
    setCanViewAll(false);
    setModalOpen(true);
  };

  const openEdit = (u: User) => {
    setEditing(u);
    setFullName(u.full_name);
    setEmail(u.email);
    setPhone(u.phone || '');
    setRole(u.role_name);
    setCanViewAll(u.can_view_all_bills);
    setModalOpen(true);
  };

  const handleSave = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      if (editing) {
        await api.put(`/staff/${editing.id}`, {
          full_name: fullName,
          email,
          phone,
          role,
          can_view_all_bills: canViewAll,
        });
        notify('Staff account updated.');
      } else {
        await api.post('/staff', {
          full_name: fullName,
          email,
          phone,
          role,
          password,
          can_view_all_bills: canViewAll,
        });
        notify('Staff account created.');
      }
      setModalOpen(false);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Save failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const toggleActive = async (u: User) => {
    try {
      await api.patch(`/staff/${u.id}/toggle-active`);
      notify(`${u.full_name} ${u.is_active ? 'deactivated' : 'activated'}.`);
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Action failed.', 'error');
    }
  };

  const handleResetPassword = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!resetTarget) return;
    setSaving(true);
    try {
      await api.post(`/staff/${resetTarget.id}/reset-password`, { new_password: newPassword });
      notify(`Password reset for ${resetTarget.full_name}.`);
      setResetTarget(null);
      setNewPassword('');
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Reset failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl font-bold text-ink">Staff &amp; Role Management</h1>
          <p className="text-sm text-muted">Create and manage Super Admin and Cashier accounts with strict role permissions.</p>
        </div>
        <Button onClick={openCreate}>
          <Plus className="h-4 w-4" aria-hidden="true" />
          <span>Add Staff Account</span>
        </Button>
      </div>

      {loading ? (
        <div className="py-12 text-center text-sm text-muted">Loading staff...</div>
      ) : (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-sm">
              <thead>
                <tr className="border-b border-line bg-canvas text-xs text-muted">
                  <th className="px-4 py-3 font-semibold">Staff Member</th>
                  <th className="px-4 py-3 font-semibold">Role</th>
                  <th className="px-4 py-3 font-semibold">Status</th>
                  <th className="px-4 py-3 font-semibold">Last Sign In</th>
                  <th className="px-4 py-3 text-right font-semibold">Actions</th>
                </tr>
              </thead>
              <tbody>
                {staff.map((u) => (
                  <tr key={u.id} className="border-b border-line last:border-0">
                    <td className="px-4 py-3">
                      <div className="font-semibold text-ink">{u.full_name}</div>
                      <div className="text-xs text-muted">{u.email}{u.phone ? ` | ${u.phone}` : ''}</div>
                    </td>
                    <td className="px-4 py-3">
                      <Badge tone={u.role_name === 'super_admin' ? 'primary' : 'neutral'}>
                        {u.role_label}
                      </Badge>
                    </td>
                    <td className="px-4 py-3">
                      <Badge tone={u.is_active ? 'success' : 'danger'}>
                        {u.is_active ? 'Active' : 'Inactive'}
                      </Badge>
                    </td>
                    <td className="px-4 py-3 text-xs text-muted">{formatDateTime(u.last_login_at)}</td>
                    <td className="px-4 py-3 text-right">
                      <div className="inline-flex gap-1.5">
                        <Button variant="secondary" size="sm" onClick={() => openEdit(u)}>
                          <Pencil className="h-3.5 w-3.5" aria-hidden="true" />
                          <span>Edit</span>
                        </Button>
                        <Button variant="secondary" size="sm" onClick={() => { setResetTarget(u); setNewPassword(''); }} title="Reset password">
                          <KeyRound className="h-3.5 w-3.5" aria-hidden="true" />
                        </Button>
                        <Button variant="ghost" size="sm" onClick={() => toggleActive(u)} title={u.is_active ? 'Deactivate' : 'Activate'}>
                          <Power className="h-3.5 w-3.5" aria-hidden="true" />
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
        title={editing ? `Edit ${editing.full_name}` : 'Create Staff Account'}
        footer={
          <>
            <Button variant="secondary" onClick={() => setModalOpen(false)}>Cancel</Button>
            <Button type="submit" form="staff-form" loading={saving}>Save</Button>
          </>
        }
      >
        <form id="staff-form" onSubmit={handleSave} className="space-y-4">
          <Input label="Full Name" required value={fullName} onChange={(e) => setFullName(e.target.value)} />
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
            <Input label="Email Address" type="email" required value={email} onChange={(e) => setEmail(e.target.value)} />
            <Input label="Phone" value={phone} onChange={(e) => setPhone(e.target.value)} />
          </div>
          <Dropdown
            label="Role"
            value={role}
            onChange={(v) => setRole(v as 'super_admin' | 'cashier')}
            options={[
              { value: 'cashier', label: 'Cashier (POS & Receipts Only)' },
              { value: 'super_admin', label: 'Super Admin (Full Control)' },
            ]}
          />
          {!editing && (
            <Input label="Initial Password (min 8 chars)" type="password" required minLength={8} value={password} onChange={(e) => setPassword(e.target.value)} />
          )}
          {role === 'cashier' && (
            <label className="flex items-center gap-2 text-sm text-ink">
              <input type="checkbox" checked={canViewAll} onChange={(e) => setCanViewAll(e.target.checked)} />
              <span>Allow cashier to view all counter bills (otherwise own bills only)</span>
            </label>
          )}
        </form>
      </Modal>

      <Modal
        open={Boolean(resetTarget)}
        onClose={() => setResetTarget(null)}
        title={`Reset Password: ${resetTarget?.full_name ?? ''}`}
        size="sm"
        footer={
          <>
            <Button variant="secondary" onClick={() => setResetTarget(null)}>Cancel</Button>
            <Button type="submit" form="reset-pw-form" loading={saving}>Update Password</Button>
          </>
        }
      >
        <form id="reset-pw-form" onSubmit={handleResetPassword} className="space-y-4">
          <Input label="New Password (min 8 chars)" type="password" required minLength={8} value={newPassword} onChange={(e) => setNewPassword(e.target.value)} />
        </form>
      </Modal>
    </div>
  );
}
