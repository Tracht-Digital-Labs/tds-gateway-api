import { AnimatedItem } from "@tracht-digital-labs/tds-shared/motion/react";
import { resolveChipVariant } from "@tracht-digital-labs/tds-shared/design";
import Timestamp from "./Timestamp";
import { PRIORITY_LABELS, TYPE_LABELS, type TicketRow } from "./ticket";

/**
 * One ticket in a list: subject and status on the first line, the facts for
 * triage on the second, the button that opens it on the right. `sender` is set by the admin board only.
 *
 * `status_color` is whatever an admin typed into the status registry.
 * `resolveChipVariant` maps the known aliases and falls back to `neutral`, so
 * the class always exists; interpolating the raw value would not.
 */
export default function TicketListRow({
  ticket: t,
  sender,
  actionLabel,
  onOpen,
}: {
  ticket: TicketRow;
  sender?: string | null;
  actionLabel: string;
  onOpen: () => void;
}) {
  return (
    <AnimatedItem className="tds-list__row">
      <div className="tds-stack tds-stack--tight">
        <div className="tds-row">
          <strong>{t.subject}</strong>
          <span className={`chip ${resolveChipVariant(t.status_color)}`}>{t.status_name}</span>
          {t.customer_action_required ? <span className="chip chip--warning">{actionLabel}</span> : null}
        </div>
        <div className="marginalia flex flex-wrap gap-x-5 gap-y-1">
          <span>#{t.id}</span>
          {sender ? <span>{sender}</span> : null}
          {t.type ? <span>{TYPE_LABELS[t.type] ?? t.type}</span> : null}
          <span>Priorität {PRIORITY_LABELS[t.priority] ?? t.priority}</span>
          <Timestamp label="Erstellt" value={t.created_at} />
          <Timestamp label="Aktualisiert" value={t.updated_at} />
        </div>
      </div>
      <button type="button" className="btn btn-ghost" aria-label={`${t.subject} öffnen`} onClick={onOpen}>
        Öffnen
      </button>
    </AnimatedItem>
  );
}
