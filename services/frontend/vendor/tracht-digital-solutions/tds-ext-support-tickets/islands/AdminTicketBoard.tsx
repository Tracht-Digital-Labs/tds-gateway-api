import { useCallback, useEffect, useState } from "react";
import { Alert, Spinner, toast } from "@tracht-digital-labs/tds-shared/components";
import { AnimatedList, Presence } from "@tracht-digital-labs/tds-shared/motion/react";
import { apiFetch, describeFailure, sendJson } from "@tracht-digital-labs/tds-shared/api";
import TicketDetailView from "./TicketDetailView";
import TicketListRow from "./TicketListRow";
import { clearTicketLink, linkedTicketId, openedFromBoard } from "./linkedTicket";
import { senderName, type TicketDetail, type TicketRow, type TicketSender } from "./ticket";
import { useTicketDetail } from "./useTicketDetail";

/**
 * The admin panel's ticket board: every ticket of every company, including the
 * contact-form and email ones that belong to none.
 *
 * It must not use the portal's `/tickets` routes: those are scoped to the
 * active company, so an admin without one saw an empty board.
 */
export default function AdminTicketBoard() {
  const [tickets, setTickets] = useState<(TicketRow & TicketSender)[] | null>(null);
  const [failure, setFailure] = useState<string | null>(null);
  const { detail, open, close } = useTicketDetail("owner");

  const loadList = useCallback(async () => {
    const res = await apiFetch("/admin/tickets").catch(() => null);
    if (res === null || !res.ok) {
      setFailure(describeFailure(res, "Tickets konnten nicht geladen werden", { adminOnly: true }));
      return;
    }
    const data = await res.json();
    setFailure(null);
    setTickets(data.tickets ?? []);
  }, []);

  useEffect(() => {
    void loadList();
  }, [loadList]);

  // Once, for a link from the board; later opens go through the list.
  useEffect(() => {
    const id = linkedTicketId();
    if (id !== null) void open(id);
  }, []);

  const board = (
    <div className="tds-stack">
      <Alert>{failure}</Alert>
      {tickets === null ? (
        failure ? null : <p><Spinner /></p>
      ) : tickets.length === 0 ? (
        <p className="tds-empty">Keine Tickets vorhanden.</p>
      ) : (
        <AnimatedList className="tds-list">
          {tickets.map((t) => (
            <TicketListRow
              key={t.id}
              ticket={t}
              sender={senderName(t)}
              actionLabel="Wartet auf Kunden"
              onOpen={() => void open(t.id)}
            />
          ))}
        </AnimatedList>
      )}
    </div>
  );

  return (
    <Presence view={detail ? `ticket-${detail.id}` : "board"}>
      {detail ? (
        <TicketDetailView
          ticket={detail}
          viewer="owner"
          statusControl={<StatusForm ticket={detail} onChanged={() => void open(detail.id)} />}
          backHref={openedFromBoard() ? "/board" : undefined}
          onBack={() => {
            close();
            clearTicketLink();
            void loadList();
          }}
          onReload={() => void open(detail.id)}
        />
      ) : (
        board
      )}
    </Presence>
  );
}

interface TicketStatus {
  id: number;
  name: string;
}

/**
 * Moves the ticket to another status. Saved with a button instead of on
 * selection, because a status change can send the customer an email.
 */
function StatusForm({ ticket, onChanged }: { ticket: TicketDetail; onChanged: () => void }) {
  const [statuses, setStatuses] = useState<TicketStatus[]>([]);
  const [selected, setSelected] = useState(ticket.status_id);
  const [failure, setFailure] = useState<string | null>(null);
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    void (async () => {
      const res = await apiFetch("/admin/ticket-statuses").catch(() => null);
      if (res === null || !res.ok) {
        setFailure(describeFailure(res, "Statusliste konnte nicht geladen werden"));
        return;
      }
      setStatuses((await res.json()).statuses ?? []);
    })();
  }, []);

  const save = async () => {
    setSaving(true);
    const res = await sendJson(`/admin/tickets/${ticket.id}`, "PATCH", { status_id: selected }).catch(() => null);
    setSaving(false);
    if (res === null || !res.ok) {
      toast.danger(describeFailure(res, "Status konnte nicht geändert werden"));
      return;
    }
    toast.success("Status geändert.");
    onChanged();
  };

  if (failure) return <Alert>{failure}</Alert>;
  if (statuses.length === 0) return null;
  return (
    <div className="flex flex-wrap items-end gap-3">
      <label className="tds-field-row">
        Status ändern
        <select className="field-boxed" value={selected} onChange={(e) => setSelected(Number(e.target.value))}>
          {statuses.map((s) => (
            <option key={s.id} value={s.id}>
              {s.name}
            </option>
          ))}
        </select>
      </label>
      <button
        type="button"
        className="btn btn-ghost"
        onClick={save}
        disabled={saving || selected === ticket.status_id}
        aria-busy={saving}
      >
        {saving ? <Spinner size="sm" /> : null}
        Status speichern
      </button>
    </div>
  );
}
