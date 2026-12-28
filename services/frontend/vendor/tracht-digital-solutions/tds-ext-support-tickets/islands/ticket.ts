/** What the ticket routes send, and the German labels for their enums. */

export interface TicketRow {
  id: number;
  subject: string;
  type?: string;
  status_name: string;
  status_color: string;
  priority: string;
  customer_action_required: number | boolean;
  /** Optional: an API older than this frontend does not send it in the list. */
  created_at?: string | null;
  updated_at?: string | null;
}

/** The admin routes add who wrote and through which channel. */
export interface TicketSender {
  source?: string;
  from_name?: string | null;
  from_email?: string | null;
  from_company?: string | null;
}

export interface Comment {
  id: number;
  author_type: "customer" | "owner";
  body: string;
  /** Only ever set on the admin routes; the portal never receives these. */
  is_internal?: number | boolean;
  created_at: string;
}

export interface Attachment {
  id: number;
  filename: string;
  size_bytes: number;
  created_at?: string | null;
}

export interface TicketDetail extends TicketRow, TicketSender {
  status_id?: number;
  description: string;
  customer_action_note: string | null;
  comments: Comment[];
  attachments: Attachment[];
}

/** Who is reading: the customer in the portal or the owner in the admin panel. */
export type Viewer = "customer" | "owner";

/** The portal routes are scoped to the active company, the admin ones are not. */
export const TICKET_PATHS: Readonly<Record<Viewer, string>> = {
  customer: "/tickets",
  owner: "/admin/tickets",
};

/** Types a customer can choose; `contact` is set by the contact-form intake only. */
export const SELECTABLE_TYPES: Readonly<Record<string, string>> = {
  question: "Frage",
  bug: "Fehler",
  feature: "Wunsch",
  other: "Sonstiges",
};

export const TYPE_LABELS: Readonly<Record<string, string>> = {
  ...SELECTABLE_TYPES,
  contact: "Kontaktanfrage",
};

export const PRIORITY_LABELS: Readonly<Record<string, string>> = {
  low: "Niedrig",
  normal: "Normal",
  high: "Hoch",
  urgent: "Dringend",
};

export const SOURCE_LABELS: Readonly<Record<string, string>> = {
  portal: "Kundenportal",
  email: "E-Mail",
  contact: "Kontaktformular",
};

/** The best name a ticket carries for its sender; portal tickets may have none. */
export function senderName(ticket: TicketSender): string | null {
  return ticket.from_name || ticket.from_company || ticket.from_email || null;
}
