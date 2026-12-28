/**
 * The board's rules without any markup: which column a record belongs to, how
 * cards are ordered, and where a dropped card lands.
 */

export type Stage = "backlog" | "open" | "in_progress" | "waiting" | "done";

export const STAGES: readonly { id: Stage; label: string }[] = [
  { id: "backlog", label: "Backlog" },
  { id: "open", label: "Offen" },
  { id: "in_progress", label: "In Bearbeitung" },
  { id: "waiting", label: "Wartet" },
  { id: "done", label: "Erledigt" },
];

export type CardKind = "ticket" | "contact";

export interface Card {
  /** Unique across both kinds, whose ids overlap. */
  key: string;
  kind: CardKind;
  id: number;
  title: string;
  sender: string;
  priority: string | null;
  createdAt: string;
  stage: Stage;
  position: number;
  href: string;
}

/** A place in a column, named by a card already in it; null is an empty column. */
export type Anchor = { key: string; side: "before" | "after" } | null;

export interface TicketRecord {
  id: number;
  subject: string;
  priority: string;
  stage: Stage;
  board_position?: number | string | null;
  from_name?: string | null;
  from_company?: string | null;
  from_email?: string | null;
  created_at: string;
}

export interface ContactRecord {
  id: number;
  name: string;
  email: string;
  company: string | null;
  subject: string | null;
  excerpt?: string | null;
  status: string;
  board_position?: number | string | null;
  created_at: string;
}

export interface TicketStatus {
  id: number;
  stage: Stage;
}

/** Spam has no column: it is not work. */
const STAGE_BY_CONTACT_STATUS: Readonly<Record<string, Stage>> = {
  backlog: "backlog",
  new: "open",
  in_progress: "in_progress",
  waiting: "waiting",
  handled: "done",
};

export const CONTACT_STATUS_BY_STAGE: Readonly<Record<Stage, string>> = {
  backlog: "backlog",
  open: "new",
  in_progress: "in_progress",
  waiting: "waiting",
  done: "handled",
};

/**
 * Smaller stands higher. A card nobody moved sorts by age, newest first, on the
 * same scale as the moved ones, so a new request needs no position to appear at
 * the top.
 */
function positionOf(record: { board_position?: number | string | null; created_at: string }): number {
  if (record.board_position != null) return Number(record.board_position);
  return -Date.parse(`${record.created_at.replace(" ", "T")}Z`) / 1000;
}

export function ticketCard(t: TicketRecord): Card {
  return {
    key: `ticket-${t.id}`,
    kind: "ticket",
    id: t.id,
    title: t.subject,
    sender: [t.from_name, t.from_company].filter(Boolean).join(", ") || t.from_email || "",
    priority: t.priority,
    createdAt: t.created_at,
    stage: t.stage,
    position: positionOf(t),
    href: `/tickets?id=${t.id}&from=board`,
  };
}

/** A request as a card, or null when its status has no column. */
export function contactCard(m: ContactRecord): Card | null {
  const stage = STAGE_BY_CONTACT_STATUS[m.status];
  if (stage === undefined) return null;
  return {
    key: `contact-${m.id}`,
    kind: "contact",
    id: m.id,
    title: m.subject || m.excerpt || "Ohne Betreff",
    sender: [m.name, m.company].filter(Boolean).join(", "),
    priority: null,
    createdAt: m.created_at,
    stage,
    position: positionOf(m),
    href: `/kontakt?id=${m.id}&from=board`,
  };
}

export function columnCards(cards: readonly Card[], stage: Stage): Card[] {
  return cards
    .filter((c) => c.stage === stage)
    .sort((a, b) => a.position - b.position || a.key.localeCompare(b.key));
}

/**
 * The position that puts `moved` at the anchor. It is measured against every
 * card of the column, including ones a filter hides, so a move in a filtered
 * view does not jump over them.
 */
export function positionAt(cards: readonly Card[], moved: Card, stage: Stage, anchor: Anchor): number {
  const column = columnCards(cards, stage).filter((c) => c.key !== moved.key);
  const at = anchor === null ? -1 : column.findIndex((c) => c.key === anchor.key);
  const index = at === -1 ? 0 : anchor!.side === "before" ? at : at + 1;
  const above = column[index - 1];
  const below = column[index];
  if (above && below) return (above.position + below.position) / 2;
  if (above) return above.position + 1;
  if (below) return below.position - 1;
  return moved.position;
}

/** Whether the anchor names the place the card already has. */
export function isSamePlace(cards: readonly Card[], moved: Card, stage: Stage, anchor: Anchor): boolean {
  if (moved.stage !== stage) return false;
  if (anchor === null || anchor.key === moved.key) return true;
  const column = columnCards(cards, stage);
  const own = column.findIndex((c) => c.key === moved.key);
  const target = column.findIndex((c) => c.key === anchor.key);
  return anchor.side === "before" ? target === own + 1 : target === own - 1;
}

export function matches(card: Card, query: string): boolean {
  const q = query.trim().toLowerCase();
  return q === "" || `${card.title} ${card.sender} #${card.id}`.toLowerCase().includes(q);
}
