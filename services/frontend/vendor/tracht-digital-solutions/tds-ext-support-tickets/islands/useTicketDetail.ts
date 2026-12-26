import { useState } from "react";
import { toast } from "@tracht-digital-labs/tds-shared/components";
import { apiFetch, describeFailure } from "@tracht-digital-labs/tds-shared/api";
import { TICKET_PATHS, type TicketDetail, type Viewer } from "./ticket";

/** The opened ticket of a board, and how to open, reload and close it. */
export function useTicketDetail(viewer: Viewer) {
  const [detail, setDetail] = useState<TicketDetail | null>(null);

  // A failure says so and leaves the view as it is: a reload that fails after
  // a reply must not throw the reader back to the list.
  const open = async (id: number) => {
    const res = await apiFetch(`${TICKET_PATHS[viewer]}/${id}`).catch(() => null);
    if (res === null || !res.ok) {
      toast.danger(describeFailure(res, "Ticket konnte nicht geöffnet werden"));
      return;
    }
    setDetail(await res.json());
  };

  return { detail, open, close: () => setDetail(null) };
}
