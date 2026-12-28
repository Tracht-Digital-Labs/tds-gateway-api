import { useEffect, useState } from "react";
import { Spinner, toast } from "@tracht-digital-labs/tds-shared/components";
import { AnimatedList, Collapse, Presence } from "@tracht-digital-labs/tds-shared/motion/react";
import { apiFetch, sendJson } from "@tracht-digital-labs/tds-shared/api";
import TicketDetailView from "./TicketDetailView";
import TicketListRow from "./TicketListRow";
import { PRIORITY_LABELS, SELECTABLE_TYPES, type TicketRow } from "./ticket";
import { useTicketDetail } from "./useTicketDetail";

/**
 * The customer portal's ticket board: the active company's tickets, one
 * ticket with its thread, and the new-ticket form. The admin panel mounts
 * `AdminTicketBoard` instead.
 */
export default function TicketBoard() {
  const [tickets, setTickets] = useState<TicketRow[] | null>(null);
  const { detail, open, close } = useTicketDetail("customer");
  const [creating, setCreating] = useState(false);

  const loadList = () =>
    apiFetch("/tickets")
      .then((r) => (r.ok ? r.json() : { tickets: [] }))
      .then((d) => setTickets(d.tickets ?? []))
      .catch(() => setTickets([]));

  useEffect(() => {
    loadList();
  }, []);

  // Plain JSX, not an inner component (which would remount on every render).
  const board = (
    <div className="tds-stack">
      <div className="tds-toolbar">
        <button
          type="button"
          className={creating ? "btn btn-ghost" : "btn btn-primary"}
          onClick={() => setCreating((v) => !v)}
        >
          {creating ? "Abbrechen" : "Neues Ticket"}
        </button>
      </div>

      <Collapse open={creating}>
        <NewTicketForm
          onCreated={() => {
            setCreating(false);
            loadList();
          }}
        />
      </Collapse>

      {tickets === null ? (
        <p><Spinner /></p>
      ) : tickets.length === 0 ? (
        <p className="tds-empty">Keine Tickets vorhanden.</p>
      ) : (
        <AnimatedList className="tds-list">
          {tickets.map((t) => (
            <TicketListRow
              key={t.id}
              ticket={t}
              actionLabel="Aktion erforderlich"
              onOpen={() => void open(t.id)}
            />
          ))}
        </AnimatedList>
      )}
    </div>
  );

  // Board ↔ one ticket, cross-faded in place. Reloading the open ticket keeps
  // its key, so a posted reply does not re-fade the whole view.
  return (
    <Presence view={detail ? `ticket-${detail.id}` : "board"}>
      {detail ? (
        <TicketDetailView
          ticket={detail}
          viewer="customer"
          onBack={() => {
            close();
            loadList();
          }}
          onReload={() => void open(detail.id)}
        />
      ) : (
        board
      )}
    </Presence>
  );
}

function NewTicketForm({ onCreated }: { onCreated: () => void }) {
  const [subject, setSubject] = useState("");
  const [description, setDescription] = useState("");
  const [type, setType] = useState("question");
  const [priority, setPriority] = useState("normal");
  const [saving, setSaving] = useState(false);

  const submit = async () => {
    if (subject.trim() === "" || description.trim() === "") return;
    setSaving(true);
    try {
      const res = await sendJson("/tickets", "POST", { subject, description, type, priority });
      if (res.ok) {
        toast.success("Ticket erstellt.");
        onCreated();
      } else {
        // Was `if (res.ok) onCreated()` with no else: a rejected ticket left
        // the form sitting there as if the button had never been pressed.
        toast.danger(`Ticket konnte nicht erstellt werden (HTTP ${res.status}).`);
      }
    } catch {
      toast.danger("Ticket konnte nicht erstellt werden, die API ist nicht erreichbar.");
    } finally {
      setSaving(false);
    }
  };

  return (
    <form
      className="tds-card tds-stack"
      onSubmit={(e) => {
        e.preventDefault();
        submit();
      }}
    >
      <input
        className="field-boxed"
        value={subject}
        onChange={(e) => setSubject(e.target.value)}
        placeholder="Betreff"
        required
      />
      <textarea
        className="field-boxed"
        value={description}
        onChange={(e) => setDescription(e.target.value)}
        placeholder="Beschreibung"
        rows={4}
        required
      />
      <div className="tds-row">
        <select
          className="field-boxed"
          value={type}
          onChange={(e) => setType(e.target.value)}
          aria-label="Typ"
        >
          {Object.entries(SELECTABLE_TYPES).map(([key, label]) => (
            <option key={key} value={key}>
              {label}
            </option>
          ))}
        </select>
        <select
          className="field-boxed"
          value={priority}
          onChange={(e) => setPriority(e.target.value)}
          aria-label="Priorität"
        >
          {Object.entries(PRIORITY_LABELS).map(([key, label]) => (
            <option key={key} value={key}>
              {label}
            </option>
          ))}
        </select>
      </div>
      <button type="submit" className="btn btn-primary" disabled={saving} aria-busy={saving}>
        {saving ? <Spinner size="sm" /> : null}
        Ticket erstellen
      </button>
    </form>
  );
}
