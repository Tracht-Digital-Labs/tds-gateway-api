import { useCallback, useEffect, useRef, useState } from "react";
import { toast } from "@tracht-digital-labs/tds-shared/components";
import { apiFetch, describeFailure, sendJson } from "@tracht-digital-labs/tds-shared/api";
import {
  CONTACT_STATUS_BY_STAGE,
  contactCard,
  isSamePlace,
  positionAt,
  ticketCard,
  type Anchor,
  type Card,
  type ContactRecord,
  type Stage,
  type TicketRecord,
  type TicketStatus,
} from "./cards";

/** Handled requests the board shows; older ones stay in the inbox. */
const HANDLED_LIMIT = 100;

async function read<T>(path: string, field: string, action: string): Promise<{ rows: T[]; failure: string | null }> {
  const res = await apiFetch(path).catch(() => null);
  if (res === null || !res.ok) return { rows: [], failure: describeFailure(res, action) };
  return { rows: (await res.json())[field] ?? [], failure: null };
}

/** Loads tickets and contact requests as cards and saves every move. */
export function useBoard() {
  const [cards, setCards] = useState<Card[] | null>(null);
  const [statuses, setStatuses] = useState<TicketStatus[]>([]);
  const [failures, setFailures] = useState<string[]>([]);
  const [saving, setSaving] = useState<ReadonlySet<string>>(new Set());
  // Moves started so far and still open. A list requested before a move ended
  // would put the card back into its old column.
  const moves = useRef({ started: 0, open: 0 });

  const load = useCallback(async () => {
    const before = moves.current.started;
    const [tickets, registry, open, handled] = await Promise.all([
      read<TicketRecord>("/admin/tickets", "tickets", "Tickets konnten nicht geladen werden"),
      read<TicketStatus>("/admin/ticket-statuses", "statuses", "Ticket-Status konnten nicht geladen werden"),
      read<ContactRecord>("/contact/messages?status=open&limit=500", "messages", "Kontaktanfragen konnten nicht geladen werden"),
      read<ContactRecord>(`/contact/messages?status=handled&limit=${HANDLED_LIMIT}`, "messages", "Erledigte Kontaktanfragen konnten nicht geladen werden"),
    ]);
    if (moves.current.open > 0 || moves.current.started !== before) return;
    setFailures([tickets, registry, open, handled].flatMap((r) => r.failure ?? []));
    setStatuses(registry.rows);
    setCards([...tickets.rows.map(ticketCard), ...[...open.rows, ...handled.rows].flatMap((m) => contactCard(m) ?? [])]);
  }, []);

  // Requests and tickets also arrive while the board stays open.
  useEffect(() => {
    void load();
    const onVisible = () => {
      if (document.visibilityState === "visible") void load();
    };
    const onNotification = () => void load();
    document.addEventListener("visibilitychange", onVisible);
    window.addEventListener("tds:notification", onNotification);
    return () => {
      document.removeEventListener("visibilitychange", onVisible);
      window.removeEventListener("tds:notification", onNotification);
    };
  }, [load]);

  const move = async (card: Card, stage: Stage, anchor: Anchor) => {
    if (cards === null || saving.has(card.key) || isSamePlace(cards, card, stage, anchor)) return;
    const status = statuses.find((s) => s.stage === stage);
    if (card.kind === "ticket" && card.stage !== stage && status === undefined) {
      toast.danger("Für diese Spalte ist kein Ticket-Status angelegt.");
      return;
    }
    const position = positionAt(cards, card, stage, anchor);
    const place = (stageNow: Stage, positionNow: number) =>
      setCards((all) => all?.map((c) => (c.key === card.key ? { ...c, stage: stageNow, position: positionNow } : c)) ?? null);

    moves.current.started += 1;
    moves.current.open += 1;
    setSaving((keys) => new Set(keys).add(card.key));
    place(stage, position);

    const res = await (card.kind === "ticket"
      ? sendJson(`/admin/tickets/${card.id}`, "PATCH", {
          board_position: position,
          // Several statuses can share a column; sorting inside it keeps the ticket's own.
          ...(card.stage === stage ? {} : { status_id: status!.id, notify: false }),
        })
      : sendJson(`/contact/messages/${card.id}`, "PATCH", {
          status: CONTACT_STATUS_BY_STAGE[stage],
          board_position: position,
        })
    ).catch(() => null);

    moves.current.open -= 1;
    setSaving((keys) => new Set([...keys].filter((k) => k !== card.key)));
    if (res === null || !res.ok) {
      place(card.stage, card.position);
      toast.danger(describeFailure(res, `„${card.title}“ konnte nicht verschoben werden`));
    }
  };

  return { cards, failures, saving, move };
}
