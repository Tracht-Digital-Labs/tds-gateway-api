import { useState, type FormEvent } from "react";
import { Alert, ConfirmDialog, Spinner, StatusChip, toast } from "@tracht-digital-labs/tds-shared/components";
import { apiFetch, describeFailure } from "@tracht-digital-labs/tds-shared/api";
import { invalidate, staleClass, useCachedJson } from "@tracht-digital-labs/tds-shared/data";
import { formatDate } from "@tracht-digital-labs/tds-shared/format";

interface Subscriber {
  id: number;
  email: string;
  lang: string;
  status: string;
  created_at: string;
  confirmed_at: string | null;
}

interface SubscriberList {
  subscribers: Subscriber[];
  matching: number;
  counts: { pending: number; confirmed: number; confirmed_de: number; confirmed_en: number };
}

const STATUS = {
  confirmed: { label: "Bestätigt", tone: "success" },
  pending: { label: "Unbestätigt", tone: "warning" },
} as const;

/** The subscriber list with search, status filter and removal. */
export default function NewsletterSubscribers({ blogKey }: { blogKey: string }) {
  const base = `/blogs/${blogKey}/newsletter/subscribers`;
  const [input, setInput] = useState("");
  const [search, setSearch] = useState("");
  const [status, setStatus] = useState("");
  const params = new URLSearchParams({ ...(search ? { q: search } : {}), ...(status ? { status } : {}) }).toString();
  const query = useCachedJson<SubscriberList>(params ? `${base}?${params}` : base);
  const [removing, setRemoving] = useState<Subscriber | null>(null);
  const [busy, setBusy] = useState(false);

  const submit = (e: FormEvent) => {
    e.preventDefault();
    setSearch(input.trim());
  };

  const remove = async () => {
    if (!removing) return;
    setBusy(true);
    const res = await apiFetch(`${base}/${removing.id}`, { method: "DELETE" }).catch(() => null);
    setBusy(false);
    setRemoving(null);
    // 404: the person unsubscribed in the meantime, which is the same result.
    if (res?.ok || res?.status === 404) {
      toast.success(`${removing.email} ist ausgetragen.`);
      invalidate(base);
    } else {
      toast.danger(describeFailure(res, "Austragen fehlgeschlagen"));
    }
  };

  const data = query.data;
  return (
    <div className="tds-stack">
      {data ? (
        <p>
          {data.counts.confirmed} bestätigt ({data.counts.confirmed_de} Deutsch, {data.counts.confirmed_en} Englisch),{" "}
          {data.counts.pending} unbestätigt
        </p>
      ) : null}
      <form className="tds-toolbar" role="search" onSubmit={submit}>
        <input className="field-boxed" type="search" aria-label="E-Mail-Adresse suchen" placeholder="E-Mail-Adresse suchen" value={input} onChange={(e) => setInput(e.target.value)} />
        <select className="field-boxed" aria-label="Status" value={status} onChange={(e) => setStatus(e.target.value)}>
          <option value="">Alle</option>
          <option value="confirmed">Bestätigt</option>
          <option value="pending">Unbestätigt</option>
        </select>
        <button className="btn btn-ghost" type="submit">Suchen</button>
      </form>

      {query.error ? (
        <Alert>
          Abonnenten konnten nicht geladen werden ({query.error.message}).
          {data ? " Die angezeigten Daten können veraltet sein." : ""}
        </Alert>
      ) : null}
      {query.loading ? <p><Spinner /></p> : null}
      {data && data.subscribers.length === 0 ? (
        <p className="tds-empty">{search || status ? "Keine Treffer." : "Noch keine Abonnenten."}</p>
      ) : null}
      {data && data.subscribers.length > 0 ? (
        <ul className={staleClass(query.stale, "tds-list")} aria-busy={query.stale}>
          {data.subscribers.map((s) => (
            <li key={s.id} className="tds-list__row">
              <span className="break-all">{s.email}</span>
              <span className="chip chip--neutral">{s.lang}</span>
              <StatusChip status={s.status} map={STATUS} />
              <span className="marginalia">seit {formatDate(s.confirmed_at ?? s.created_at)}</span>
              <button className="btn btn-ghost ml-auto" type="button" aria-label={`${s.email} austragen`} onClick={() => setRemoving(s)}>
                Austragen
              </button>
            </li>
          ))}
        </ul>
      ) : null}
      {data && data.matching > data.subscribers.length ? (
        <p className="marginalia">
          Die neuesten {data.subscribers.length} von {data.matching}. Ältere finden Sie über die Suche.
        </p>
      ) : null}

      <ConfirmDialog
        open={removing !== null}
        title="Abonnenten austragen?"
        message={removing ? `${removing.email} wird gelöscht und bekommt keinen Newsletter mehr.` : null}
        confirmLabel="Austragen"
        busy={busy}
        onConfirm={() => void remove()}
        onCancel={() => setRemoving(null)}
      />
    </div>
  );
}
