import React, { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import { ChefHat, Lock } from 'lucide-react';
import { useAuth } from '../../context/AuthContext';
import { useSiteConfig } from '../../context/SiteConfigContext';
import { ApiError } from '../../lib/api';
import { Button } from '../../components/ui/Button';
import { Input } from '../../components/ui/Input';

export function LoginPage() {
  const { login } = useAuth();
  const { site } = useSiteConfig();
  const navigate = useNavigate();

  const [email, setEmail] = useState('admin@hearthandcrumb.in');
  const [password, setPassword] = useState('');
  const [error, setError] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const bakeryName = site?.business?.bakery_name || 'Hearth & Crumb Bakery';

  const handleSubmit = async (e: React.FormEvent) => {
    e.preventDefault();
    setError('');
    setSubmitting(true);
    try {
      const user = await login(email, password);
      navigate(user.role_name === 'super_admin' ? '/admin/dashboard' : '/admin/pos', { replace: true });
    } catch (err) {
      if (err instanceof ApiError) {
        setError(err.message);
      } else {
        setError('Unable to sign in right now. Please try again.');
      }
    } finally {
      setSubmitting(false);
    }
  };

  return (
    <div className="flex min-h-screen flex-col items-center justify-center bg-canvas px-4 py-10">
      <div className="w-full max-w-md rounded-xl border border-line bg-surface p-6 shadow-md sm:p-8">
        <div className="flex items-center gap-3">
          <span className="flex h-11 w-11 items-center justify-center rounded-xl bg-primary text-[var(--action-primary-text)]">
            <ChefHat className="h-6 w-6" aria-hidden="true" />
          </span>
          <div>
            <h1 className="font-display text-xl font-bold text-ink">{bakeryName}</h1>
            <p className="text-xs text-muted">Staff &amp; Super Admin Portal</p>
          </div>
        </div>

        <form onSubmit={handleSubmit} className="mt-6 space-y-4">
          {error && (
            <div role="alert" className="rounded-lg border border-line bg-danger-bg px-3.5 py-2.5 text-sm font-medium text-danger-text">
              {error}
            </div>
          )}

          <Input
            label="Email Address"
            type="email"
            autoComplete="username"
            required
            value={email}
            onChange={(e) => setEmail(e.target.value)}
            placeholder="admin@hearthandcrumb.in"
          />

          <Input
            label="Password"
            type="password"
            autoComplete="current-password"
            required
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            placeholder="Enter your password"
          />

          <Button type="submit" loading={submitting} className="w-full" size="lg">
            <Lock className="h-4 w-4" aria-hidden="true" />
            <span>Sign In</span>
          </Button>
        </form>

        <div className="mt-6 rounded-lg border border-line bg-canvas p-3.5 text-xs text-muted">
          <div className="font-semibold text-ink">Starter Shop Accounts</div>
          <div className="mt-1">Super Admin: admin@hearthandcrumb.in / Admin@1234</div>
          <div>Cashier POS: cashier@hearthandcrumb.in / Cashier@1234</div>
        </div>

        <div className="mt-5 text-center">
          <Link to="/" className="text-xs font-medium text-primary hover:underline">
            Return to Public Bakery Website
          </Link>
        </div>
      </div>
    </div>
  );
}
