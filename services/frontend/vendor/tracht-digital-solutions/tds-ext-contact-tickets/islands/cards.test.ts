import { describe, expect, it } from "vitest";
import {
  CONTACT_STATUS_BY_STAGE,
  STAGES,
  columnCards,
  contactCard,
  isSamePlace,
  matches,
  positionAt,
  ticketCard,
  type Card,
} from "./cards";

const contact = (id: number, over = {}) =>
  contactCard({ id, name: "Erika", email: "e@example.de", company: null, subject: `S${id}`, status: "new", created_at: "2026-12-01 10:00:00", ...over })!;

const at = (id: number, position: number, stage: Card["stage"] = "backlog"): Card => ({ ...contact(id), stage, position });
const keys = (cards: Card[]) => cards.map((c) => c.id);

describe("columns", () => {
  it("maps every column to a contact status and back", () => {
    for (const { id } of STAGES) {
      expect(contact(1, { status: CONTACT_STATUS_BY_STAGE[id] }).stage).toBe(id);
    }
  });

  it("gives spam no card", () => {
    expect(contactCard({ id: 1, name: "x", email: "x", company: null, subject: null, status: "spam", created_at: "2026-12-01 10:00:00" })).toBeNull();
  });

  it("keeps a ticket and a request with the same id apart", () => {
    const ticket = ticketCard({ id: 1, subject: "T", priority: "normal", stage: "open", created_at: "2026-12-01 10:00:00" });
    expect(ticket.key).not.toBe(contact(1).key);
  });
});

describe("order", () => {
  it("sorts untouched cards newest first", () => {
    const old = contact(1);
    const recent = contact(2, { created_at: "2026-12-02 10:00:00" });
    expect(keys(columnCards([old, recent], "open"))).toEqual([2, 1]);
  });

  it("reads a position the API sends as a string", () => {
    expect(contact(1, { board_position: "-2.5" }).position).toBe(-2.5);
  });

  const cards = [at(1, 10), at(2, 20), at(3, 30), at(4, 5, "open")];
  const moved = (card: Card, stage: Card["stage"], anchor: Parameters<typeof positionAt>[3]) =>
    keys(columnCards(cards.map((c) => (c.key === card.key ? { ...c, stage, position: positionAt(cards, card, stage, anchor) } : c)), stage));

  it("drops a card between, above and below others", () => {
    const card = cards[3]!;
    expect(moved(card, "backlog", { key: "contact-2", side: "before" })).toEqual([1, 4, 2, 3]);
    expect(moved(card, "backlog", { key: "contact-1", side: "before" })).toEqual([4, 1, 2, 3]);
    expect(moved(card, "backlog", { key: "contact-3", side: "after" })).toEqual([1, 2, 3, 4]);
  });

  it("sorts inside a column, past the card's own place", () => {
    expect(moved(cards[0]!, "backlog", { key: "contact-3", side: "after" })).toEqual([2, 3, 1]);
    expect(moved(cards[2]!, "backlog", { key: "contact-1", side: "after" })).toEqual([1, 3, 2]);
  });

  it("recognises a drop that changes nothing", () => {
    expect(isSamePlace(cards, cards[1]!, "backlog", { key: "contact-1", side: "after" })).toBe(true);
    expect(isSamePlace(cards, cards[1]!, "backlog", { key: "contact-3", side: "before" })).toBe(true);
    expect(isSamePlace(cards, cards[1]!, "backlog", { key: "contact-3", side: "after" })).toBe(false);
    expect(isSamePlace(cards, cards[1]!, "open", null)).toBe(false);
  });
});

it("finds a card by title, sender or number", () => {
  const card = contact(42);
  expect(matches(card, "erika")).toBe(true);
  expect(matches(card, "#42")).toBe(true);
  expect(matches(card, "nichts")).toBe(false);
});
