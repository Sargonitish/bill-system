import React, { createContext, useCallback, useContext, useEffect, useState } from 'react';
import { api } from '../lib/api';
import type { PublicSitePayload } from '../lib/types';

interface SiteConfigContextValue {
  site: PublicSitePayload | null;
  loading: boolean;
  refreshSite: () => Promise<void>;
}

const SiteConfigContext = createContext<SiteConfigContextValue | null>(null);

export function SiteConfigProvider({ children }: { children: React.ReactNode }) {
  const [site, setSite] = useState<PublicSitePayload | null>(null);
  const [loading, setLoading] = useState(true);

  const refreshSite = useCallback(async () => {
    try {
      const data = await api.get<PublicSitePayload>('/public/site');
      setSite(data);
      if (data.website?.site_title) {
        document.title = data.website.site_title;
      }
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void refreshSite();
  }, [refreshSite]);

  return (
    <SiteConfigContext.Provider value={{ site, loading, refreshSite }}>
      {children}
    </SiteConfigContext.Provider>
  );
}

export function useSiteConfig(): SiteConfigContextValue {
  const ctx = useContext(SiteConfigContext);
  if (!ctx) {
    throw new Error('useSiteConfig must be used inside SiteConfigProvider');
  }
  return ctx;
}
