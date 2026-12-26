/** The ticket a link names (`/tickets?id=42`), or null. */
export function linkedTicketId(): number | null {
  const id = Number(new URLSearchParams(window.location.search).get("id"));
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** The board links its cards with `from=board`, so "back" returns there. */
export function openedFromBoard(): boolean {
  return new URLSearchParams(window.location.search).get("from") === "board";
}

/** Drops the link's parameters once the ticket is closed, so a reload shows the list. */
export function clearTicketLink(): void {
  if (window.location.search === "") return;
  window.history.replaceState(window.history.state, "", window.location.pathname);
}
