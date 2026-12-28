import { useState } from "react";
import { useCachedJson } from "@tracht-digital-labs/tds-shared/data";

interface ShortLink {
  slug: string;
  label: string;
  url: string;
  active: boolean;
}

/**
 * Insert one of the shop's short links into the text. They live in the shop
 * extension; without it, or without the right to read it, there is nothing to
 * offer and nothing is shown.
 */
export default function ShortLinkPicker({ onPick }: { onPick: (markdown: string) => void }) {
  const query = useCachedJson<{ links: ShortLink[] }>("/shop/links");
  const links = (query.data?.links ?? []).filter((link) => link.active);
  const [slug, setSlug] = useState("");
  if (links.length === 0) return null;

  const insert = () => {
    const link = links.find((l) => l.slug === slug);
    if (!link) return;
    onPick(`[${link.label}](${link.url})`);
    setSlug("");
  };

  return (
    <>
      <select
        className="field-boxed"
        aria-label="Affiliate-Link wählen"
        value={slug}
        onChange={(e) => setSlug(e.target.value)}
      >
        <option value="">Affiliate-Link wählen</option>
        {links.map((link) => (
          <option key={link.slug} value={link.slug}>
            {link.label}
          </option>
        ))}
      </select>
      <button type="button" className="btn btn-ghost" disabled={slug === ""} onClick={insert}>
        Link einfügen
      </button>
    </>
  );
}
