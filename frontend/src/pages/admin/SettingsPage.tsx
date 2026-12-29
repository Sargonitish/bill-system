import React, { useCallback, useEffect, useState } from 'react';
import { Database, Download, RotateCcw, Shield, Upload } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import type { BusinessSettings } from '../../lib/types';
import { formatDateTime } from '../../lib/format';
import { useSiteConfig } from '../../context/SiteConfigContext';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, ConfirmDialog } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input, Textarea } from '../../components/ui/Input';
import { Dropdown } from '../../components/ui/Select';

interface AuditLogRow {
  id: number;
  action: string;
  entity_type: string;
  summary: string;
  user_name: string | null;
  ip_address: string | null;
  created_at: string;
}

interface BackupItem {
  filename: string;
  size: number;
  created_at: string;
}

type SettingsTab = 'general' | 'billing' | 'hours' | 'password' | 'audit' | 'backups';

export function SettingsPage() {
  const { notify } = useToast();
  const { refreshSite } = useSiteConfig();
  const [tab, setTab] = useState<SettingsTab>('general');
  const [settings, setSettings] = useState<BusinessSettings | null>(null);
  const [auditLogs, setAuditLogs] = useState<AuditLogRow[]>([]);
  const [backups, setBackups] = useState<BackupItem[]>([]);
  const [restoreTarget, setRestoreTarget] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  const [currPw, setCurrPw] = useState('');
  const [newPw, setNewPw] = useState('');
  const [confPw, setConfPw] = useState('');

  const load = useCallback(async () => {
    const [s, logs, bks] = await Promise.all([
      api.get<BusinessSettings>('/settings'),
      api.get<AuditLogRow[]>('/audit-logs'),
      api.get<{ driver: string; backups: BackupItem[] }>('/backups'),
    ]);
    setSettings(s);
    setAuditLogs(logs);
    setBackups(bks.backups);
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  const handleSaveSettings = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!settings) return;
    setSaving(true);
    try {
      await api.put('/settings', settings);
      await refreshSite();
      notify('Business settings saved.');
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Save failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const handleChangePassword = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      await api.post('/auth/change-password', {
        current_password: currPw,
        new_password: newPw,
        confirm_password: confPw,
      });
      setCurrPw('');
      setNewPw('');
      setConfPw('');
      notify('Your password has been updated.');
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Password change failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const handleCreateBackup = async () => {
    setSaving(true);
    try {
      await api.post('/backups/create');
      notify('Database backup created.');
      await load();
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Backup failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const handleRestore = async () => {
    if (!restoreTarget) return;
    setSaving(true);
    try {
      await api.post('/backups/restore', { filename: restoreTarget });
      notify(`Database restored from ${restoreTarget}.`);
      setRestoreTarget(null);
      await Promise.all([load(), refreshSite()]);
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Restore failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  if (!settings) {
    return <div className="py-12 text-center text-sm text-muted">Loading settings...</div>;
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="font-display text-2xl font-bold text-ink">Application Settings</h1>
        <p className="text-sm text-muted">Configure bakery profile, GST/tax rules, invoice format, hours, security, audit logs, and backups.</p>
      </div>

      <div className="flex flex-wrap gap-2">
        {(
          [
            ['general', 'Bakery Profile'],
            ['billing', 'Tax, Invoice & Receipts'],
            ['hours', 'Opening Hours & Payments'],
            ['password', 'Change Password'],
            ['audit', 'Audit Logs'],
            ['backups', 'Backup & Restore'],
          ] as Array<[SettingsTab, string]>
        ).map(([id, label]) => (
          <Button key={id} variant={tab === id ? 'primary' : 'secondary'} size="sm" onClick={() => setTab(id)}>
            {label}
          </Button>
        ))}
      </div>

      {tab === 'general' && (
        <Card className="p-6">
          <form onSubmit={handleSaveSettings} className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Input label="Bakery Name" required value={settings.bakery_name} onChange={(e) => setSettings({ ...settings, bakery_name: e.target.value })} />
              <Input label="GSTIN (Optional)" value={settings.gstin || ''} onChange={(e) => setSettings({ ...settings, gstin: e.target.value })} />
            </div>
            <Textarea label="Business Address" value={settings.address} onChange={(e) => setSettings({ ...settings, address: e.target.value })} />
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Input label="Phone Number" value={settings.phone} onChange={(e) => setSettings({ ...settings, phone: e.target.value })} />
              <Input label="Email Address" type="email" value={settings.email} onChange={(e) => setSettings({ ...settings, email: e.target.value })} />
            </div>
            <div className="space-y-2">
              <label className="text-sm font-medium text-ink">Bakery Logo</label>
              <div className="flex items-center gap-4">
                {settings.logo_path && <img src={settings.logo_path} alt="Logo" className="h-14 w-14 rounded-lg object-cover border border-line" />}
                <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-line bg-surface px-3 py-2 text-xs font-medium text-ink hover:bg-subtle">
                  <Upload className="h-4 w-4" aria-hidden="true" />
                  <span>Upload Logo</span>
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="hidden"
                    onChange={async (e) => {
                      const f = e.target.files?.[0];
                      if (!f) return;
                      const fd = new FormData();
                      fd.append('image', f);
                      fd.append('folder', 'branding');
                      const res = await api.upload<{ image_path: string }>('/uploads', fd);
                      setSettings({ ...settings, logo_path: res.image_path });
                      notify('Logo uploaded. Click Save Settings to apply.');
                    }}
                  />
                </label>
              </div>
            </div>
            <Button type="submit" loading={saving}>Save Profile Settings</Button>
          </form>
        </Card>
      )}

      {tab === 'billing' && (
        <Card className="p-6">
          <form onSubmit={handleSaveSettings} className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <Input label="Currency Code" value={settings.currency_code} onChange={(e) => setSettings({ ...settings, currency_code: e.target.value })} />
              <Input label="Currency Symbol" value={settings.currency_symbol} onChange={(e) => setSettings({ ...settings, currency_symbol: e.target.value })} />
              <Input label="Tax Label" value={settings.tax_label || 'GST'} onChange={(e) => setSettings({ ...settings, tax_label: e.target.value })} />
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <Input label="Tax Rate (%)" type="number" step="0.01" value={String(settings.tax_rate ?? 5)} onChange={(e) => setSettings({ ...settings, tax_rate: Number(e.target.value) })} />
              <Input label="Invoice Prefix" value={settings.invoice_prefix || 'HCB'} onChange={(e) => setSettings({ ...settings, invoice_prefix: e.target.value })} />
              <Input label="Next Invoice Sequence" type="number" min="1" value={String(settings.invoice_next_number ?? 1)} onChange={(e) => setSettings({ ...settings, invoice_next_number: Number(e.target.value) })} />
            </div>
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Dropdown
                label="Default Receipt Format"
                value={settings.default_receipt_format || '80mm'}
                onChange={(v) => setSettings({ ...settings, default_receipt_format: v as '80mm' | 'a4' })}
                options={[
                  { value: '80mm', label: '80mm Thermal Receipt' },
                  { value: 'a4', label: 'A4 Standard Invoice' },
                ]}
              />
              <Input label="Receipt Header Note" value={settings.receipt_header_text || ''} onChange={(e) => setSettings({ ...settings, receipt_header_text: e.target.value })} />
            </div>
            <Input label="Receipt Footer Note" value={settings.receipt_footer_text || ''} onChange={(e) => setSettings({ ...settings, receipt_footer_text: e.target.value })} />
            <div className="grid grid-cols-1 gap-3 rounded-lg border border-line bg-canvas p-3 text-sm sm:grid-cols-2">
              <label className="flex items-center gap-2">
                <input type="checkbox" checked={Boolean(settings.tax_enabled)} onChange={(e) => setSettings({ ...settings, tax_enabled: e.target.checked })} />
                <span>Enable Tax Calculation</span>
              </label>
              <label className="flex items-center gap-2">
                <input type="checkbox" checked={Boolean(settings.tax_inclusive)} onChange={(e) => setSettings({ ...settings, tax_inclusive: e.target.checked })} />
                <span>Prices Include Tax (Tax-Inclusive)</span>
              </label>
              <label className="flex items-center gap-2">
                <input type="checkbox" checked={Boolean(settings.show_gstin_on_receipt)} onChange={(e) => setSettings({ ...settings, show_gstin_on_receipt: e.target.checked })} />
                <span>Print GSTIN on Receipts</span>
              </label>
              <label className="flex items-center gap-2">
                <input type="checkbox" checked={Boolean(settings.show_cashier_on_receipt)} onChange={(e) => setSettings({ ...settings, show_cashier_on_receipt: e.target.checked })} />
                <span>Print Cashier Name on Receipts</span>
              </label>
            </div>
            <Button type="submit" loading={saving}>Save Billing Configuration</Button>
          </form>
        </Card>
      )}

      {tab === 'hours' && (
        <Card className="p-6">
          <form onSubmit={handleSaveSettings} className="space-y-6">
            <div>
              <h2 className="text-base font-semibold text-ink">Accepted Payment Methods</h2>
              <div className="mt-3 flex flex-wrap gap-4">
                {(settings.payment_methods || []).map((pm, idx) => (
                  <label key={pm.key} className="flex items-center gap-2 rounded-lg border border-line bg-canvas px-3 py-2 text-sm">
                    <input
                      type="checkbox"
                      checked={pm.enabled}
                      onChange={(e) => {
                        const next = [...(settings.payment_methods || [])];
                        next[idx] = { ...next[idx], enabled: e.target.checked };
                        setSettings({ ...settings, payment_methods: next });
                      }}
                    />
                    <span>{pm.label}</span>
                  </label>
                ))}
              </div>
            </div>

            <div>
              <h2 className="text-base font-semibold text-ink">Shop Opening Hours</h2>
              <div className="mt-3 space-y-2">
                {(settings.opening_hours || []).map((h, idx) => (
                  <div key={h.day} className="grid grid-cols-2 items-center gap-3 rounded-lg border border-line bg-canvas p-2.5 sm:grid-cols-4">
                    <span className="text-sm font-semibold text-ink">{h.day}</span>
                    <Input
                      type="time"
                      value={h.open}
                      disabled={h.closed}
                      onChange={(e) => {
                        const next = [...(settings.opening_hours || [])];
                        next[idx] = { ...next[idx], open: e.target.value };
                        setSettings({ ...settings, opening_hours: next });
                      }}
                    />
                    <Input
                      type="time"
                      value={h.close}
                      disabled={h.closed}
                      onChange={(e) => {
                        const next = [...(settings.opening_hours || [])];
                        next[idx] = { ...next[idx], close: e.target.value };
                        setSettings({ ...settings, opening_hours: next });
                      }}
                    />
                    <label className="flex items-center gap-2 text-xs text-ink">
                      <input
                        type="checkbox"
                        checked={h.closed}
                        onChange={(e) => {
                          const next = [...(settings.opening_hours || [])];
                          next[idx] = { ...next[idx], closed: e.target.checked };
                          setSettings({ ...settings, opening_hours: next });
                        }}
                      />
                      <span>Closed</span>
                    </label>
                  </div>
                ))}
              </div>
            </div>
            <Button type="submit" loading={saving}>Save Hours &amp; Payment Options</Button>
          </form>
        </Card>
      )}

      {tab === 'password' && (
        <Card className="max-w-lg p-6">
          <form onSubmit={handleChangePassword} className="space-y-4">
            <Input label="Current Password" type="password" required value={currPw} onChange={(e) => setCurrPw(e.target.value)} />
            <Input label="New Password (min 8 chars)" type="password" required minLength={8} value={newPw} onChange={(e) => setNewPw(e.target.value)} />
            <Input label="Confirm New Password" type="password" required minLength={8} value={confPw} onChange={(e) => setConfPw(e.target.value)} />
            <Button type="submit" loading={saving}>Update Password</Button>
          </form>
        </Card>
      )}

      {tab === 'audit' && (
        <Card className="overflow-hidden">
          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead>
                <tr className="border-b border-line bg-canvas text-muted">
                  <th className="px-4 py-3 font-semibold">Timestamp</th>
                  <th className="px-4 py-3 font-semibold">User</th>
                  <th className="px-4 py-3 font-semibold">Action</th>
                  <th className="px-4 py-3 font-semibold">Summary</th>
                  <th className="px-4 py-3 font-semibold">IP</th>
                </tr>
              </thead>
              <tbody>
                {auditLogs.map((log) => (
                  <tr key={log.id} className="border-b border-line last:border-0">
                    <td className="px-4 py-2.5 text-muted">{formatDateTime(log.created_at)}</td>
                    <td className="px-4 py-2.5 font-medium text-ink">{log.user_name || 'System'}</td>
                    <td className="px-4 py-2.5"><Badge tone="neutral">{log.action}</Badge></td>
                    <td className="px-4 py-2.5 text-ink">{log.summary}</td>
                    <td className="px-4 py-2.5 text-muted">{log.ip_address || '-'}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </Card>
      )}

      {tab === 'backups' && (
        <div className="space-y-4">
          <Card className="flex flex-wrap items-center justify-between gap-4 p-5">
            <div className="flex items-center gap-3">
              <Database className="h-6 w-6 text-primary" aria-hidden="true" />
              <div>
                <div className="font-semibold text-ink">Database Backup &amp; Restore</div>
                <div className="text-xs text-muted">Active database driver: <strong>{settings.db_driver?.toUpperCase()}</strong></div>
              </div>
            </div>
            <Button onClick={handleCreateBackup} loading={saving}>
              <Shield className="h-4 w-4" aria-hidden="true" />
              <span>Create Backup Now</span>
            </Button>
          </Card>

          <Card className="divide-y divide-line">
            {backups.length === 0 ? (
              <div className="p-8 text-center text-sm text-muted">No backups created yet. Click &quot;Create Backup Now&quot; to save a snapshot.</div>
            ) : (
              backups.map((bk) => (
                <div key={bk.filename} className="flex flex-wrap items-center justify-between gap-3 p-4 text-sm">
                  <div>
                    <div className="font-semibold text-ink">{bk.filename}</div>
                    <div className="text-xs text-muted">
                      {(bk.size / 1024).toFixed(1)} KB | Created {formatDateTime(bk.created_at)}
                    </div>
                  </div>
                  <div className="flex gap-2">
                    <a
                      href={`/api/v1/backups/${encodeURIComponent(bk.filename)}/download`}
                      className="inline-flex min-h-9 items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-xs font-semibold text-ink hover:bg-subtle"
                    >
                      <Download className="h-3.5 w-3.5" aria-hidden="true" />
                      <span>Download</span>
                    </a>
                    <Button variant="secondary" size="sm" onClick={() => setRestoreTarget(bk.filename)}>
                      <RotateCcw className="h-3.5 w-3.5" aria-hidden="true" />
                      <span>Restore</span>
                    </Button>
                  </div>
                </div>
              ))
            )}
          </Card>
        </div>
      )}

      <ConfirmDialog
        open={Boolean(restoreTarget)}
        onClose={() => setRestoreTarget(null)}
        onConfirm={handleRestore}
        title="Restore Database Backup"
        message={`Restore the entire bakery database from "${restoreTarget}"? Any changes made after that snapshot will be replaced.`}
        confirmLabel="Restore Backup"
        destructive
        loading={saving}
      />
    </div>
  );
}
