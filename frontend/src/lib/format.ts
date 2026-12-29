export function formatCurrency(amount: number | string | null | undefined, symbol = '₹'): string {
  const num = Number(amount ?? 0);
  if (!Number.isFinite(num)) {
    return `${symbol}0.00`;
  }
  const formatted = new Intl.NumberFormat('en-IN', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  }).format(num);
  return `${symbol}${formatted}`;
}

export function formatNumber(value: number | string | null | undefined, maxDecimals = 3): string {
  const num = Number(value ?? 0);
  if (!Number.isFinite(num)) {
    return '0';
  }
  return new Intl.NumberFormat('en-IN', {
    maximumFractionDigits: maxDecimals,
  }).format(num);
}

export function formatDateTime(value: string | null | undefined): string {
  if (!value) {
    return '-';
  }
  const parsed = new Date(value.replace(' ', 'T'));
  if (Number.isNaN(parsed.getTime())) {
    return value;
  }
  return new Intl.DateTimeFormat('en-IN', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(parsed);
}

export function formatDate(value: string | null | undefined): string {
  if (!value) {
    return '-';
  }
  const parsed = new Date(value.length === 10 ? `${value}T00:00:00` : value.replace(' ', 'T'));
  if (Number.isNaN(parsed.getTime())) {
    return value;
  }
  return new Intl.DateTimeFormat('en-IN', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  }).format(parsed);
}

export const UNIT_LABELS: Record<string, string> = {
  piece: 'Piece',
  kg: 'Kg',
  gram: 'Gram',
  packet: 'Packet',
  box: 'Box',
  litre: 'Litre',
};

export function unitStep(unit: string): number {
  if (unit === 'kg' || unit === 'litre') {
    return 0.25;
  }
  if (unit === 'gram') {
    return 50;
  }
  return 1;
}
