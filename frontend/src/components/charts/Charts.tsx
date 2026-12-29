import React from 'react';
import { formatCurrency } from '../../lib/format';

export function AreaTrendChart({
  data,
  title = 'Daily Sales Trend',
}: {
  data: Array<{ label: string; sales: number; bills?: number }>;
  title?: string;
}) {
  if (!data || data.length === 0) {
    return <p className="py-8 text-center text-sm text-muted">No sales data available.</p>;
  }

  const width = 640;
  const height = 220;
  const padX = 44;
  const padY = 24;
  const plotW = width - padX * 2;
  const plotH = height - padY * 2;

  const maxVal = Math.max(100, ...data.map((d) => d.sales));
  const stepX = data.length > 1 ? plotW / (data.length - 1) : plotW;

  const points = data.map((d, i) => {
    const x = padX + i * stepX;
    const y = padY + plotH - (d.sales / maxVal) * plotH;
    return { x, y, ...d };
  });

  const linePath = points.map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`).join(' ');
  const areaPath = `${linePath} L ${(padX + (data.length - 1) * stepX).toFixed(1)} ${(padY + plotH).toFixed(1)} L ${padX} ${(padY + plotH).toFixed(1)} Z`;

  return (
    <div className="w-full overflow-x-auto">
      <svg
        viewBox={`0 0 ${width} ${height}`}
        role="img"
        aria-label={title}
        className="h-56 w-full min-w-[420px]"
      >
        <title>{title}</title>
        {[0, 0.25, 0.5, 0.75, 1].map((frac) => {
          const y = padY + plotH - frac * plotH;
          return (
            <g key={frac}>
              <line
                x1={padX}
                y1={y}
                x2={width - padX}
                y2={y}
                stroke="var(--border-default)"
                strokeDasharray="3 3"
              />
              <text x={padX - 6} y={y + 3} textAnchor="end" fontSize="10" fill="var(--text-secondary)">
                {Math.round(maxVal * frac)}
              </text>
            </g>
          );
        })}

        <path d={areaPath} fill="var(--action-primary-tint)" opacity="0.7" />
        <path d={linePath} fill="none" stroke="var(--action-primary)" strokeWidth="2.5" strokeLinejoin="round" />

        {points.map((p, idx) => (
          <g key={p.label + idx}>
            <circle cx={p.x} cy={p.y} r="3.5" fill="var(--action-primary)">
              <title>
                {p.label}: {formatCurrency(p.sales)}
              </title>
            </circle>
            {(idx === 0 || idx === points.length - 1 || idx % 2 === 0) && (
              <text x={p.x} y={height - 6} textAnchor="middle" fontSize="9.5" fill="var(--text-secondary)">
                {p.label}
              </text>
            )}
          </g>
        ))}
      </svg>
    </div>
  );
}

export function BarBreakdownChart({
  data,
  title = 'Category Revenue Breakdown',
}: {
  data: Array<{ label: string; value: number }>;
  title?: string;
}) {
  if (!data || data.length === 0) {
    return <p className="py-8 text-center text-sm text-muted">No breakdown data available.</p>;
  }

  const maxVal = Math.max(1, ...data.map((d) => d.value));

  return (
    <div className="space-y-3" role="img" aria-label={title}>
      {data.map((row) => {
        const pct = Math.max(4, Math.round((row.value / maxVal) * 100));
        return (
          <div key={row.label} className="space-y-1">
            <div className="flex items-center justify-between text-xs">
              <span className="truncate font-medium text-ink">{row.label}</span>
              <span className="tabular-nums font-semibold text-ink">{formatCurrency(row.value)}</span>
            </div>
            <div className="h-2.5 w-full overflow-hidden rounded-full bg-subtle">
              <div
                className="h-full rounded-full bg-primary transition-all"
                style={{ width: `${pct}%` }}
              />
            </div>
          </div>
        );
      })}
    </div>
  );
}
