import React, { useCallback, useEffect, useState } from 'react';
import { ArrowDown, ArrowUp, ExternalLink, Plus, Trash2, Upload } from 'lucide-react';
import { api, ApiError } from '../../lib/api';
import type {
  GalleryItem,
  OfferItem,
  WebsiteBanner,
  WebsiteSection,
  WebsiteSettings,
} from '../../lib/types';
import { useSiteConfig } from '../../context/SiteConfigContext';
import { useToast } from '../../context/ToastContext';
import { Badge, Card, Modal } from '../../components/ui/Primitives';
import { Button } from '../../components/ui/Button';
import { Input, Textarea } from '../../components/ui/Input';

interface ContactMsg {
  id: number;
  sender_name: string;
  sender_email: string;
  sender_phone: string;
  subject: string;
  message: string;
  is_read: boolean;
  created_at: string;
}

type CmsTab = 'hero' | 'sections' | 'banners' | 'about' | 'gallery' | 'offers' | 'contact' | 'messages';

export function CmsPage() {
  const { notify } = useToast();
  const { refreshSite } = useSiteConfig();
  const [tab, setTab] = useState<CmsTab>('hero');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);

  const [ws, setWs] = useState<WebsiteSettings | null>(null);
  const [sections, setSections] = useState<WebsiteSection[]>([]);
  const [banners, setBanners] = useState<WebsiteBanner[]>([]);
  const [gallery, setGallery] = useState<GalleryItem[]>([]);
  const [offers, setOffers] = useState<OfferItem[]>([]);
  const [messages, setMessages] = useState<ContactMsg[]>([]);

  // Modal states for adding items
  const [sectionModal, setSectionModal] = useState(false);
  const [newSecTitle, setNewSecTitle] = useState('');
  const [newSecSub, setNewSecSub] = useState('');
  const [newSecBody, setNewSecBody] = useState('');

  const [bannerModal, setBannerModal] = useState(false);
  const [newBanTitle, setNewBanTitle] = useState('');
  const [newBanSub, setNewBanSub] = useState('');
  const [newBanImg, setNewBanImg] = useState('');

  const [galleryModal, setGalleryModal] = useState(false);
  const [newGalTitle, setNewGalTitle] = useState('');
  const [newGalCaption, setNewGalCaption] = useState('');
  const [newGalTag, setNewGalTag] = useState('Bakehouse');
  const [newGalImg, setNewGalImg] = useState('');

  const [offerModal, setOfferModal] = useState(false);
  const [newOffTitle, setNewOffTitle] = useState('');
  const [newOffBadge, setNewOffBadge] = useState('Limited Offer');
  const [newOffLabel, setNewOffLabel] = useState('');
  const [newOffDesc, setNewOffDesc] = useState('');
  const [newOffStart, setNewOffStart] = useState('');
  const [newOffEnd, setNewOffEnd] = useState('');
  const [newOffImg, setNewOffImg] = useState('');

  const loadAll = useCallback(async () => {
    setLoading(true);
    try {
      const [s, secs, bans, gals, offs, msgs] = await Promise.all([
        api.get<WebsiteSettings>('/cms/settings'),
        api.get<WebsiteSection[]>('/cms/sections'),
        api.get<WebsiteBanner[]>('/cms/banners'),
        api.get<GalleryItem[]>('/cms/gallery'),
        api.get<OfferItem[]>('/cms/offers'),
        api.get<ContactMsg[]>('/cms/contact-messages'),
      ]);
      setWs(s);
      setSections(secs);
      setBanners(bans);
      setGallery(gals);
      setOffers(offs);
      setMessages(msgs);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void loadAll();
  }, [loadAll]);

  const uploadImage = async (file: File, folder: string): Promise<string> => {
    const fd = new FormData();
    fd.append('image', file);
    fd.append('folder', folder);
    const res = await api.upload<{ image_path: string }>('/uploads', fd);
    return res.image_path;
  };

  const saveWebsiteSettings = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!ws) return;
    setSaving(true);
    try {
      await api.put('/cms/settings', ws);
      await refreshSite();
      notify('Website content saved and published live.');
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Save failed.', 'error');
    } finally {
      setSaving(false);
    }
  };

  const toggleSection = async (sec: WebsiteSection) => {
    await api.put(`/cms/sections/${sec.id}`, { ...sec, is_enabled: !sec.is_enabled });
    await Promise.all([loadAll(), refreshSite()]);
    notify(`Section "${sec.title}" ${!sec.is_enabled ? 'enabled' : 'disabled'}.`);
  };

  const moveSection = async (idx: number, dir: -1 | 1) => {
    const next = [...sections];
    const target = idx + dir;
    if (target < 0 || target >= next.length) return;
    [next[idx], next[target]] = [next[target], next[idx]];
    setSections(next);
    await api.patch('/cms/sections/reorder', { ordered_ids: next.map((s) => s.id) });
    await refreshSite();
    notify('Homepage section order updated.');
  };

  const addCustomSection = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      await api.post('/cms/sections', { title: newSecTitle, subtitle: newSecSub, body: newSecBody });
      setSectionModal(false);
      setNewSecTitle('');
      setNewSecSub('');
      setNewSecBody('');
      await Promise.all([loadAll(), refreshSite()]);
      notify('Custom homepage section added.');
    } finally {
      setSaving(false);
    }
  };

  const deleteSection = async (id: number) => {
    try {
      await api.del(`/cms/sections/${id}`);
      await Promise.all([loadAll(), refreshSite()]);
      notify('Section deleted.');
    } catch (err) {
      notify(err instanceof ApiError ? err.message : 'Cannot delete section.', 'error');
    }
  };

  const addBanner = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newBanImg) {
      notify('Please upload a banner image first.', 'error');
      return;
    }
    setSaving(true);
    try {
      await api.post('/cms/banners', { title: newBanTitle, subtitle: newBanSub, image_path: newBanImg });
      setBannerModal(false);
      setNewBanTitle('');
      setNewBanSub('');
      setNewBanImg('');
      await Promise.all([loadAll(), refreshSite()]);
      notify('Banner added.');
    } finally {
      setSaving(false);
    }
  };

  const addGalleryPhoto = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!newGalImg) {
      notify('Please upload a photo first.', 'error');
      return;
    }
    setSaving(true);
    try {
      await api.post('/cms/gallery', {
        title: newGalTitle,
        caption: newGalCaption,
        category_tag: newGalTag,
        image_path: newGalImg,
      });
      setGalleryModal(false);
      setNewGalTitle('');
      setNewGalCaption('');
      setNewGalImg('');
      await Promise.all([loadAll(), refreshSite()]);
      notify('Photo added to gallery.');
    } finally {
      setSaving(false);
    }
  };

  const addOffer = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    try {
      await api.post('/cms/offers', {
        title: newOffTitle,
        badge_text: newOffBadge,
        discount_label: newOffLabel,
        description: newOffDesc,
        starts_at: newOffStart || null,
        ends_at: newOffEnd || null,
        banner_image_path: newOffImg || null,
        is_active: true,
        is_featured: true,
      });
      setOfferModal(false);
      setNewOffTitle('');
      setNewOffLabel('');
      setNewOffDesc('');
      setNewOffImg('');
      await Promise.all([loadAll(), refreshSite()]);
      notify('Promotional offer published.');
    } finally {
      setSaving(false);
    }
  };

  if (loading || !ws) {
    return <div className="py-12 text-center text-sm text-muted">Loading website CMS...</div>;
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h1 className="font-display text-2xl font-bold text-ink">Website Content Management</h1>
          <p className="text-sm text-muted">Edit every public website section, banner, gallery image, offer, and legal page live.</p>
        </div>
        <a
          href="/"
          target="_blank"
          rel="noreferrer"
          className="inline-flex min-h-10 items-center gap-2 rounded-md border border-line bg-surface px-4 py-2 text-xs font-semibold text-ink hover:bg-subtle"
        >
          <span>View Live Website</span>
          <ExternalLink className="h-3.5 w-3.5" aria-hidden="true" />
        </a>
      </div>

      <div className="flex flex-wrap gap-2">
        {(
          [
            ['hero', 'SEO & Hero'],
            ['sections', 'Homepage Sections'],
            ['banners', 'Banners'],
            ['about', 'About & Legal'],
            ['gallery', 'Gallery'],
            ['offers', 'Offers'],
            ['contact', 'Contact & Social'],
            ['messages', `Inquiries (${messages.filter((m) => !m.is_read).length})`],
          ] as Array<[CmsTab, string]>
        ).map(([id, label]) => (
          <Button key={id} variant={tab === id ? 'primary' : 'secondary'} size="sm" onClick={() => setTab(id)}>
            {label}
          </Button>
        ))}
      </div>

      {tab === 'hero' && (
        <Card className="p-6">
          <form onSubmit={saveWebsiteSettings} className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Input label="Website Title" required value={ws.site_title} onChange={(e) => setWs({ ...ws, site_title: e.target.value })} />
              <Input label="Hero Badge Text" value={ws.hero_badge} onChange={(e) => setWs({ ...ws, hero_badge: e.target.value })} />
            </div>
            <Textarea label="SEO Meta Description" value={ws.meta_description} onChange={(e) => setWs({ ...ws, meta_description: e.target.value })} />
            <Input label="Hero Headline" required value={ws.hero_title} onChange={(e) => setWs({ ...ws, hero_title: e.target.value })} />
            <Textarea label="Hero Subtitle" value={ws.hero_subtitle} onChange={(e) => setWs({ ...ws, hero_subtitle: e.target.value })} />
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <Input label="Primary CTA Label" value={ws.hero_cta_label} onChange={(e) => setWs({ ...ws, hero_cta_label: e.target.value })} />
              <Input label="Primary CTA Link" value={ws.hero_cta_link} onChange={(e) => setWs({ ...ws, hero_cta_link: e.target.value })} />
            </div>
            <div className="space-y-2">
              <label className="text-sm font-medium text-ink">Hero Image</label>
              <div className="flex items-center gap-4">
                {ws.hero_image_path && <img src={ws.hero_image_path} alt="Hero" className="h-20 w-32 rounded-lg object-cover border border-line" />}
                <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-line bg-surface px-3 py-2 text-xs font-medium text-ink hover:bg-subtle">
                  <Upload className="h-4 w-4" aria-hidden="true" />
                  <span>Change Hero Photo</span>
                  <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    className="hidden"
                    onChange={async (e) => {
                      const f = e.target.files?.[0];
                      if (!f) return;
                      const p = await uploadImage(f, 'cms');
                      setWs({ ...ws, hero_image_path: p });
                      notify('Hero image uploaded. Click Save Changes to publish.');
                    }}
                  />
                </label>
              </div>
            </div>
            <Button type="submit" loading={saving}>Save Changes</Button>
          </form>
        </Card>
      )}

      {tab === 'sections' && (
        <div className="space-y-4">
          <div className="flex justify-end">
            <Button onClick={() => setSectionModal(true)}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              <span>Add Custom Section</span>
            </Button>
          </div>
          <Card className="divide-y divide-line">
            {sections.map((sec, idx) => (
              <div key={sec.id} className="flex flex-wrap items-center justify-between gap-3 p-4">
                <div>
                  <div className="flex items-center gap-2">
                    <span className="font-semibold text-ink">{sec.title}</span>
                    <Badge tone="neutral">{sec.section_type}</Badge>
                    <Badge tone={sec.is_enabled ? 'success' : 'neutral'}>
                      {sec.is_enabled ? 'Visible' : 'Hidden'}
                    </Badge>
                  </div>
                  {sec.subtitle && <div className="mt-0.5 text-xs text-muted">{sec.subtitle}</div>}
                </div>
                <div className="flex items-center gap-1.5">
                  <Button variant="ghost" size="sm" onClick={() => moveSection(idx, -1)} disabled={idx === 0} aria-label="Move up">
                    <ArrowUp className="h-4 w-4" aria-hidden="true" />
                  </Button>
                  <Button variant="ghost" size="sm" onClick={() => moveSection(idx, 1)} disabled={idx === sections.length - 1} aria-label="Move down">
                    <ArrowDown className="h-4 w-4" aria-hidden="true" />
                  </Button>
                  <Button variant="secondary" size="sm" onClick={() => toggleSection(sec)}>
                    {sec.is_enabled ? 'Disable' : 'Enable'}
                  </Button>
                  {!sec.is_system && (
                    <Button variant="ghost" size="sm" onClick={() => deleteSection(sec.id)} aria-label="Delete section">
                      <Trash2 className="h-4 w-4 text-danger-text" aria-hidden="true" />
                    </Button>
                  )}
                </div>
              </div>
            ))}
          </Card>
        </div>
      )}

      {tab === 'banners' && (
        <div className="space-y-4">
          <div className="flex justify-end">
            <Button onClick={() => setBannerModal(true)}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              <span>Upload Banner</span>
            </Button>
          </div>
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
            {banners.map((b) => (
              <Card key={b.id} className="overflow-hidden">
                <img src={b.image_path} alt={b.title} className="h-44 w-full object-cover" />
                <div className="flex items-center justify-between p-4">
                  <div>
                    <div className="font-semibold text-ink">{b.title}</div>
                    <div className="text-xs text-muted">{b.subtitle}</div>
                  </div>
                  <Button
                    variant="ghost"
                    size="sm"
                    onClick={async () => {
                      await api.del(`/cms/banners/${b.id}`);
                      await Promise.all([loadAll(), refreshSite()]);
                      notify('Banner removed.');
                    }}
                  >
                    <Trash2 className="h-4 w-4 text-danger-text" aria-hidden="true" />
                  </Button>
                </div>
              </Card>
            ))}
          </div>
        </div>
      )}

      {tab === 'about' && (
        <Card className="p-6">
          <form onSubmit={saveWebsiteSettings} className="space-y-4">
            <Input label="About Section Heading" value={ws.about_title} onChange={(e) => setWs({ ...ws, about_title: e.target.value })} />
            <Textarea label="About Summary" value={ws.about_summary} onChange={(e) => setWs({ ...ws, about_summary: e.target.value })} />
            <Textarea label="Full Bakery Story" rows={4} value={ws.about_story} onChange={(e) => setWs({ ...ws, about_story: e.target.value })} />
            <Textarea label="Bakery Mission" value={ws.about_mission} onChange={(e) => setWs({ ...ws, about_mission: e.target.value })} />
            <Textarea label="Footer About Text" value={ws.footer_about} onChange={(e) => setWs({ ...ws, footer_about: e.target.value })} />
            <Input label="Footer Copyright Line" value={ws.footer_copyright} onChange={(e) => setWs({ ...ws, footer_copyright: e.target.value })} />
            <Textarea label="Privacy Policy (HTML)" rows={4} value={ws.privacy_policy_html} onChange={(e) => setWs({ ...ws, privacy_policy_html: e.target.value })} />
            <Textarea label="Terms & Conditions (HTML)" rows={4} value={ws.terms_conditions_html} onChange={(e) => setWs({ ...ws, terms_conditions_html: e.target.value })} />
            <Button type="submit" loading={saving}>Save Content</Button>
          </form>
        </Card>
      )}

      {tab === 'gallery' && (
        <div className="space-y-4">
          <div className="flex justify-end">
            <Button onClick={() => setGalleryModal(true)}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              <span>Add Gallery Photo</span>
            </Button>
          </div>
          <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            {gallery.map((g) => (
              <Card key={g.id} className="overflow-hidden">
                <img src={g.image_path} alt={g.title} className="h-44 w-full object-cover" />
                <div className="flex items-center justify-between p-3.5">
                  <div>
                    <div className="font-semibold text-ink">{g.title}</div>
                    <div className="text-xs text-muted">{g.category_tag}</div>
                  </div>
                  <Button
                    variant="ghost"
                    size="sm"
                    onClick={async () => {
                      await api.del(`/cms/gallery/${g.id}`);
                      await Promise.all([loadAll(), refreshSite()]);
                      notify('Photo removed.');
                    }}
                  >
                    <Trash2 className="h-4 w-4 text-danger-text" aria-hidden="true" />
                  </Button>
                </div>
              </Card>
            ))}
          </div>
        </div>
      )}

      {tab === 'offers' && (
        <div className="space-y-4">
          <div className="flex justify-end">
            <Button onClick={() => setOfferModal(true)}>
              <Plus className="h-4 w-4" aria-hidden="true" />
              <span>Create Promotional Offer</span>
            </Button>
          </div>
          <div className="grid grid-cols-1 gap-4 md:grid-cols-2">
            {offers.map((o) => (
              <Card key={o.id} className="p-4">
                <div className="flex items-start justify-between gap-2">
                  <div>
                    <Badge tone="primary">{o.badge_text}</Badge>
                    <h3 className="mt-2 font-display text-lg font-semibold text-ink">{o.title}</h3>
                    <p className="mt-1 text-xs text-muted">{o.description}</p>
                  </div>
                  <Button
                    variant="ghost"
                    size="sm"
                    onClick={async () => {
                      await api.del(`/cms/offers/${o.id}`);
                      await Promise.all([loadAll(), refreshSite()]);
                      notify('Offer deleted.');
                    }}
                  >
                    <Trash2 className="h-4 w-4 text-danger-text" aria-hidden="true" />
                  </Button>
                </div>
              </Card>
            ))}
          </div>
        </div>
      )}

      {tab === 'contact' && (
        <Card className="p-6">
          <form onSubmit={saveWebsiteSettings} className="space-y-4">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
              <Input label="Contact Email" value={ws.contact_email} onChange={(e) => setWs({ ...ws, contact_email: e.target.value })} />
              <Input label="Contact Phone" value={ws.contact_phone} onChange={(e) => setWs({ ...ws, contact_phone: e.target.value })} />
              <Input label="WhatsApp Number" value={ws.contact_whatsapp} onChange={(e) => setWs({ ...ws, contact_whatsapp: e.target.value })} />
            </div>
            <Input label="Google Maps Link" value={ws.map_embed_url} onChange={(e) => setWs({ ...ws, map_embed_url: e.target.value })} />
            <div className="space-y-2">
              <div className="text-sm font-medium text-ink">Social Media Links</div>
              {(ws.social_links || []).map((s, idx) => (
                <div key={idx} className="grid grid-cols-1 gap-2 sm:grid-cols-2">
                  <Input
                    value={s.label}
                    onChange={(e) => {
                      const next = [...ws.social_links];
                      next[idx] = { ...next[idx], label: e.target.value };
                      setWs({ ...ws, social_links: next });
                    }}
                    placeholder="Platform Label"
                  />
                  <Input
                    value={s.url}
                    onChange={(e) => {
                      const next = [...ws.social_links];
                      next[idx] = { ...next[idx], url: e.target.value };
                      setWs({ ...ws, social_links: next });
                    }}
                    placeholder="https://..."
                  />
                </div>
              ))}
            </div>
            <Button type="submit" loading={saving}>Save Contact &amp; Social</Button>
          </form>
        </Card>
      )}

      {tab === 'messages' && (
        <Card className="divide-y divide-line">
          {messages.length === 0 ? (
            <div className="p-8 text-center text-sm text-muted">No customer inquiries yet.</div>
          ) : (
            messages.map((m) => (
              <div key={m.id} className="flex flex-wrap items-start justify-between gap-4 p-4">
                <div className="space-y-1">
                  <div className="flex items-center gap-2">
                    <span className="font-semibold text-ink">{m.subject || 'Bakery Inquiry'}</span>
                    <Badge tone={m.is_read ? 'neutral' : 'primary'}>{m.is_read ? 'Read' : 'New'}</Badge>
                  </div>
                  <div className="text-xs text-muted">
                    From {m.sender_name} ({m.sender_email}{m.sender_phone ? `, ${m.sender_phone}` : ''})
                  </div>
                  <p className="text-sm text-ink">{m.message}</p>
                </div>
                <div className="flex gap-2">
                  {!m.is_read && (
                    <Button
                      variant="secondary"
                      size="sm"
                      onClick={async () => {
                        await api.patch(`/cms/contact-messages/${m.id}`, { is_read: true });
                        await loadAll();
                      }}
                    >
                      Mark Read
                    </Button>
                  )}
                  <Button
                    variant="ghost"
                    size="sm"
                    onClick={async () => {
                      await api.del(`/cms/contact-messages/${m.id}`);
                      await loadAll();
                    }}
                  >
                    <Trash2 className="h-4 w-4 text-danger-text" aria-hidden="true" />
                  </Button>
                </div>
              </div>
            ))
          )}
        </Card>
      )}

      {/* Modals */}
      <Modal
        open={sectionModal}
        onClose={() => setSectionModal(false)}
        title="Add Custom Homepage Section"
        footer={
          <>
            <Button variant="secondary" onClick={() => setSectionModal(false)}>Cancel</Button>
            <Button type="submit" form="add-sec-form" loading={saving}>Add Section</Button>
          </>
        }
      >
        <form id="add-sec-form" onSubmit={addCustomSection} className="space-y-4">
          <Input label="Section Heading" required value={newSecTitle} onChange={(e) => setNewSecTitle(e.target.value)} />
          <Input label="Subtitle" value={newSecSub} onChange={(e) => setNewSecSub(e.target.value)} />
          <Textarea label="Body Content" rows={4} value={newSecBody} onChange={(e) => setNewSecBody(e.target.value)} />
        </form>
      </Modal>

      <Modal
        open={bannerModal}
        onClose={() => setBannerModal(false)}
        title="Upload Homepage Banner"
        footer={
          <>
            <Button variant="secondary" onClick={() => setBannerModal(false)}>Cancel</Button>
            <Button type="submit" form="add-ban-form" loading={saving}>Save Banner</Button>
          </>
        }
      >
        <form id="add-ban-form" onSubmit={addBanner} className="space-y-4">
          <Input label="Banner Title" required value={newBanTitle} onChange={(e) => setNewBanTitle(e.target.value)} />
          <Input label="Subtitle" value={newBanSub} onChange={(e) => setNewBanSub(e.target.value)} />
          <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-line bg-surface px-3 py-2 text-xs font-medium text-ink hover:bg-subtle">
            <Upload className="h-4 w-4" aria-hidden="true" />
            <span>{newBanImg ? 'Image Uploaded (Replace)' : 'Choose Banner Image'}</span>
            <input
              type="file"
              accept="image/jpeg,image/png,image/webp"
              className="hidden"
              onChange={async (e) => {
                const f = e.target.files?.[0];
                if (f) setNewBanImg(await uploadImage(f, 'banners'));
              }}
            />
          </label>
        </form>
      </Modal>

      <Modal
        open={galleryModal}
        onClose={() => setGalleryModal(false)}
        title="Add Gallery Photo"
        footer={
          <>
            <Button variant="secondary" onClick={() => setGalleryModal(false)}>Cancel</Button>
            <Button type="submit" form="add-gal-form" loading={saving}>Add Photo</Button>
          </>
        }
      >
        <form id="add-gal-form" onSubmit={addGalleryPhoto} className="space-y-4">
          <Input label="Title" required value={newGalTitle} onChange={(e) => setNewGalTitle(e.target.value)} />
          <Input label="Category Tag" value={newGalTag} onChange={(e) => setNewGalTag(e.target.value)} />
          <Input label="Caption" value={newGalCaption} onChange={(e) => setNewGalCaption(e.target.value)} />
          <label className="inline-flex cursor-pointer items-center gap-2 rounded-md border border-line bg-surface px-3 py-2 text-xs font-medium text-ink hover:bg-subtle">
            <Upload className="h-4 w-4" aria-hidden="true" />
            <span>{newGalImg ? 'Photo Uploaded (Replace)' : 'Upload Photo'}</span>
            <input
              type="file"
              accept="image/jpeg,image/png,image/webp"
              className="hidden"
              onChange={async (e) => {
                const f = e.target.files?.[0];
                if (f) setNewGalImg(await uploadImage(f, 'gallery'));
              }}
            />
          </label>
        </form>
      </Modal>

      <Modal
        open={offerModal}
        onClose={() => setOfferModal(false)}
        title="Create Promotional Offer"
        footer={
          <>
            <Button variant="secondary" onClick={() => setOfferModal(false)}>Cancel</Button>
            <Button type="submit" form="add-off-form" loading={saving}>Publish Offer</Button>
          </>
        }
      >
        <form id="add-off-form" onSubmit={addOffer} className="space-y-4">
          <Input label="Offer Title" required value={newOffTitle} onChange={(e) => setNewOffTitle(e.target.value)} />
          <div className="grid grid-cols-2 gap-3">
            <Input label="Badge Label" value={newOffBadge} onChange={(e) => setNewOffBadge(e.target.value)} />
            <Input label="Discount Highlight" value={newOffLabel} onChange={(e) => setNewOffLabel(e.target.value)} placeholder="e.g., 15% Off" />
          </div>
          <Textarea label="Description" required value={newOffDesc} onChange={(e) => setNewOffDesc(e.target.value)} />
          <div className="grid grid-cols-2 gap-3">
            <Input label="Start Date" type="date" value={newOffStart} onChange={(e) => setNewOffStart(e.target.value)} />
            <Input label="End Date" type="date" value={newOffEnd} onChange={(e) => setNewOffEnd(e.target.value)} />
          </div>
        </form>
      </Modal>
    </div>
  );
}
