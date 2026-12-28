import { useCallback, useEffect, useState } from "react";
import { Alert, ConfirmDialog, Spinner, toast } from "@tracht-digital-labs/tds-shared/components";
import { AnimatedItem, AnimatedList, TabIndicator } from "@tracht-digital-labs/tds-shared/motion/react";
import { apiFetch, sendJson } from "@tracht-digital-labs/tds-shared/api";
import {
  STATUS_LABELS,
  WORK_MODE_LABELS,
  formatDate,
  linkLabel,
  type PoolEntry,
  type Status,
} from "./poolEntry";

const FILTERS: { value: Status | ""; label: string }[] = [
  { value: "new", label: STATUS_LABELS.new },
  { value: "contacted", label: STATUS_LABELS.contacted },
  { value: "archived", label: STATUS_LABELS.archived },
  { value: "", label: "Alle" },
];

/**
 * The freelancer pool: who signed up, with skills, links and contact data,
 * filtered by status and searchable. Each entry carries an internal note and
 * can be erased for good when someone asks to be removed.
 */
export default function PoolList() {
  const [entries, setEntries] = useState<PoolEntry[] | null>(null);
  const [failed, setFailed] = useState(false);
  const [filter, setFilter] = useState<Status | "">("new");
  const [search, setSearch] = useState("");
  const [query, setQuery] = useState("");
  const [pendingDelete, setPendingDelete] = useState<PoolEntry | null>(null);
  const [deleting, setDeleting] = useState(false);

  useEffect(() => {
    const t = setTimeout(() => setQuery(search.trim()), 300);
    return () => clearTimeout(t);
  }, [search]);

  const load = useCallback(async () => {
    const params = new URLSearchParams();
    if (filter) params.set("status", filter);
    if (query) params.set("q", query);
    try {
      const res = await apiFetch(`/freelancer-pool/entries?${params}`);
      if (!res.ok) throw new Error(String(res.status));
      const data = (await res.json()) as { entries?: PoolEntry[] };
      setFailed(false);
      setEntries(data.entries ?? []);
    } catch {
      // A failed load is a state, not "nobody signed up": keep it visible.
      setFailed(true);
      setEntries([]);
    }
  }, [filter, query]);

  useEffect(() => {
    void load();
  }, [load]);

  const patch = async (entry: PoolEntry, body: Record<string, unknown>, done: string) => {
    const res = await sendJson(`/freelancer-pool/entries/${entry.id}`, "PATCH", body).catch(() => null);
    if (res === null) {
      toast.danger("Speichern fehlgeschlagen, die API ist nicht erreichbar.");
      return false;
    }
    if (!res.ok) {
      toast.danger(`Speichern fehlgeschlagen (HTTP ${res.status}).`);
      return false;
    }
    toast.success(done);
    void load();
    return true;
  };

  const confirmDelete = async () => {
    const entry = pendingDelete;
    if (!entry) return;
    setDeleting(true);
    try {
      const res = await apiFetch(`/freelancer-pool/entries/${entry.id}`, { method: "DELETE" });
      if (!res.ok) {
        toast.danger(`Löschen fehlgeschlagen (HTTP ${res.status}).`);
        return;
      }
      toast.success(`Eintrag von ${entry.name} gelöscht.`);
      void load();
    } catch {
      toast.danger("Löschen fehlgeschlagen, die API ist nicht erreichbar.");
    } finally {
      setDeleting(false);
      setPendingDelete(null);
    }
  };

  return (
    <div className="tds-stack">
      <div className="tds-toolbar">
        {FILTERS.map((f) => (
          <button
            key={f.value || "all"}
            type="button"
            className={`chip tds-tab chip--${filter === f.value ? "info" : "neutral"}`}
            aria-pressed={filter === f.value}
            onClick={() => setFilter(f.value)}
          >
            {f.label}
            {filter === f.value ? <TabIndicator group="freelancer-pool-status" /> : null}
          </button>
        ))}
      </div>
      <div className="tds-toolbar">
        <label className="tds-field-row">
          Suche
          <input
            className="field-boxed"
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Name, E-Mail, Schwerpunkt, Ort …"
          />
        </label>
      </div>

      {failed ? <Alert>Der Freelancer-Pool konnte nicht geladen werden.</Alert> : null}

      {entries === null ? (
        <p>
          <Spinner />
        </p>
      ) : entries.length === 0 ? (
        <p className="tds-empty">{failed ? "Keine Daten." : query ? "Keine Treffer." : "Keine Einträge."}</p>
      ) : (
        <AnimatedList className="tds-list">
          {entries.map((entry) => (
            <AnimatedItem key={entry.id} className="tds-list__row">
              <EntryCard
                entry={entry}
                onStatus={(status) =>
                  void patch(entry, { status }, `${entry.name}: ${STATUS_LABELS[status]}.`)
                }
                onNote={(note) => patch(entry, { note }, "Notiz gespeichert.")}
                onDelete={() => setPendingDelete(entry)}
              />
            </AnimatedItem>
          ))}
        </AnimatedList>
      )}

      <ConfirmDialog
        open={pendingDelete !== null}
        title={`Eintrag von „${pendingDelete?.name ?? ""}“ löschen?`}
        message="Der Eintrag wird endgültig entfernt. Das lässt sich nicht rückgängig machen."
        confirmLabel="Endgültig löschen"
        busy={deleting}
        onConfirm={() => void confirmDelete()}
        onCancel={() => setPendingDelete(null)}
      />
    </div>
  );
}

function EntryCard({
  entry,
  onStatus,
  onNote,
  onDelete,
}: {
  entry: PoolEntry;
  onStatus: (status: Status) => void;
  onNote: (note: string) => Promise<boolean>;
  onDelete: () => void;
}) {
  const [note, setNote] = useState(entry.note ?? "");
  const where = [entry.location, entry.work_mode ? WORK_MODE_LABELS[entry.work_mode] : null]
    .filter(Boolean)
    .join(" · ");

  return (
    <article className="tds-stack tds-stack--tight w-full">
      <div className="tds-row">
        <strong>{entry.name}</strong>
        <span className="chip chip--neutral">{STATUS_LABELS[entry.status]}</span>
        <span className="text-xs opacity-60">eingetragen am {formatDate(entry.created_at)}</span>
      </div>
      <p>{entry.skills}</p>
      {where ? <p className="text-xs opacity-60">{where}</p> : null}
      <p className="tds-row">
        <a href={`mailto:${entry.email}`}>{entry.email}</a>
        {entry.phone ? <a href={`tel:${entry.phone.replace(/[^0-9+]/g, "")}`}>{entry.phone}</a> : null}
      </p>
      {entry.links.length > 0 ? (
        <ul className="tds-row">
          {entry.links.map((url) => (
            <li key={url}>
              <a href={url} target="_blank" rel="noopener noreferrer">
                {linkLabel(url)}
              </a>
            </li>
          ))}
        </ul>
      ) : null}
      {entry.message ? <p className="whitespace-pre-line">{entry.message}</p> : null}
      <p className="text-xs opacity-60">
        Einwilligung am {formatDate(entry.consent_at)} (Fassung {entry.consent_version})
      </p>
      <div className="tds-toolbar">
        <label className="tds-field-row grow">
          Notiz
          <textarea className="field-boxed" rows={2} value={note} onChange={(e) => setNote(e.target.value)} />
        </label>
        <button
          type="button"
          className="btn"
          disabled={note === (entry.note ?? "")}
          onClick={() => void onNote(note)}
        >
          Notiz speichern
        </button>
      </div>
      <div className="tds-toolbar">
        <label className="tds-field-row">
          Status
          <select
            className="field-boxed"
            value={entry.status}
            onChange={(e) => onStatus(e.target.value as Status)}
          >
            {(Object.keys(STATUS_LABELS) as Status[]).map((s) => (
              <option key={s} value={s}>
                {STATUS_LABELS[s]}
              </option>
            ))}
          </select>
        </label>
        <button type="button" className="btn btn-danger ml-auto" onClick={onDelete}>
          Löschen
        </button>
      </div>
    </article>
  );
}
