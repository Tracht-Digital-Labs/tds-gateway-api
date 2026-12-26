import { useState, type DragEvent } from "react";
import { Alert, Segmented, Spinner } from "@tracht-digital-labs/tds-shared/components";
import Timestamp from "./Timestamp";
import { STAGES, columnCards, matches, type Anchor, type Card, type CardKind, type Stage } from "./cards";
import { useBoard } from "./useBoard";

/** Finished cards shown before "Alle anzeigen". */
const DONE_LIMIT = 15;

const KIND_LABELS: Readonly<Record<CardKind, string>> = { ticket: "Ticket", contact: "Kontaktanfrage" };

const URGENCY: Readonly<Record<string, { label: string; chip: string }>> = {
  high: { label: "Hoch", chip: "chip chip--warning" },
  urgent: { label: "Dringend", chip: "chip chip--danger" },
};

interface DropTarget {
  stage: Stage;
  anchor: Anchor;
}

/**
 * Tickets and contact requests on one board. Cards move by drag and drop or,
 * for touch and keyboard, with the select on each card.
 */
export default function KanbanBoard() {
  const { cards, failures, saving, move } = useBoard();
  const [kind, setKind] = useState<CardKind | "all">("all");
  const [query, setQuery] = useState("");
  const [allDone, setAllDone] = useState(false);
  const [dragged, setDragged] = useState<Card | null>(null);
  const [target, setTarget] = useState<DropTarget | null>(null);

  const endDrag = () => {
    setDragged(null);
    setTarget(null);
  };

  const drop = (event: DragEvent) => {
    event.preventDefault();
    if (dragged && target) void move(dragged, target.stage, target.anchor);
    endDrag();
  };

  if (cards === null) return <p><Spinner /></p>;
  const visible = cards.filter((c) => (kind === "all" || c.kind === kind) && matches(c, query));

  return (
    <div className="tds-stack">
      <div className="tds-toolbar">
        <Segmented
          label="Anzeigen"
          value={kind}
          onChange={setKind}
          options={[["all", "Alle"], ["ticket", "Tickets"], ["contact", "Kontaktanfragen"]] as const}
        />
        <label className="tds-field-row">
          Suche
          <input
            className="field-boxed"
            type="search"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder="Titel, Name, Nr."
          />
        </label>
      </div>
      {failures.map((failure) => (
        <Alert key={failure}>{failure}</Alert>
      ))}
      <p className="marginalia m-0">Beim Verschieben geht keine E-Mail an den Kunden.</p>

      <div className="flex min-h-[60vh] gap-3 overflow-x-auto pb-4">
        {STAGES.map(({ id: stage, label }) => {
          const column = columnCards(visible, stage);
          const shown = stage === "done" && !allDone ? column.slice(0, DONE_LIMIT) : column;
          const last = shown.filter((c) => c.key !== dragged?.key).at(-1);
          const columnTarget: DropTarget = { stage, anchor: last ? { key: last.key, side: "after" } : null };
          const isTarget = target?.stage === stage;
          return (
            <section
              key={stage}
              aria-label={label}
              className={`tds-stack tds-stack--tight w-72 shrink-0 rounded-lg xl:w-auto xl:min-w-56 xl:flex-1 bg-[var(--tds-hover-wash)] p-2 ${isTarget ? "outline-2 -outline-offset-2 outline-dashed outline-[var(--tds-panel-accent)]" : ""}`}
              onDragOver={(e) => {
                if (!dragged) return;
                e.preventDefault();
                setTarget(columnTarget);
              }}
              onDrop={drop}
            >
              <h2 className="tds-row tds-row--between m-0 px-1 text-base font-semibold">
                {label}
                <span className="chip chip--neutral">{column.length}</span>
              </h2>
              {column.length === 0 ? <p className="marginalia m-0 px-1">Keine Karten</p> : null}
              <ul className="m-0 flex list-none flex-col gap-2 p-0">
                {shown.map((card) => (
                  <BoardCard
                    key={card.key}
                    card={card}
                    busy={saving.has(card.key)}
                    faded={dragged?.key === card.key}
                    marker={isTarget && target.anchor?.key === card.key ? target.anchor.side : null}
                    onDragStart={() => setDragged(card)}
                    onDragEnd={endDrag}
                    onDragOver={(side) => {
                      if (dragged) setTarget({ stage, anchor: { key: card.key, side } });
                    }}
                    onMove={(to) => {
                      const first = columnCards(cards, to)[0];
                      void move(card, to, first ? { key: first.key, side: "before" } : null);
                    }}
                  />
                ))}
              </ul>
              {column.length > shown.length ? (
                <button type="button" className="btn btn-ghost" onClick={() => setAllDone(true)}>
                  Alle {column.length} anzeigen
                </button>
              ) : null}
            </section>
          );
        })}
      </div>
    </div>
  );
}

function BoardCard({
  card,
  busy,
  faded,
  marker,
  onDragStart,
  onDragEnd,
  onDragOver,
  onMove,
}: {
  card: Card;
  busy: boolean;
  faded: boolean;
  /** The edge a dragged card would be inserted at. */
  marker: "before" | "after" | null;
  onDragStart: () => void;
  onDragEnd: () => void;
  onDragOver: (side: "before" | "after") => void;
  onMove: (stage: Stage) => void;
}) {
  const urgency = card.priority ? URGENCY[card.priority] : undefined;
  return (
    <li
      className={`tds-card tds-stack tds-stack--tight relative cursor-grab p-3 ${faded ? "opacity-50" : ""}`}
      draggable={!busy}
      aria-busy={busy}
      onDragStart={(e) => {
        // Firefox starts no drag without data.
        e.dataTransfer.setData("text/plain", card.title);
        e.dataTransfer.effectAllowed = "move";
        onDragStart();
      }}
      onDragEnd={onDragEnd}
      onDragOver={(e) => {
        e.preventDefault();
        e.stopPropagation();
        const box = e.currentTarget.getBoundingClientRect();
        onDragOver(e.clientY < box.top + box.height / 2 ? "before" : "after");
      }}
    >
      {marker ? (
        <span
          aria-hidden="true"
          className={`absolute inset-x-0 h-1 rounded-full bg-[var(--tds-panel-accent)] ${marker === "before" ? "-top-1.5" : "-bottom-1.5"}`}
        />
      ) : null}
      <span className="flex flex-wrap gap-2">
        <span className={card.kind === "ticket" ? "chip chip--info" : "chip chip--neutral"}>{KIND_LABELS[card.kind]}</span>
        {urgency ? <span className={urgency.chip}>{urgency.label}</span> : null}
      </span>
      {/* Not draggable itself, or dragging the title would drag its address. */}
      <a className="line-clamp-3 break-words font-semibold" href={card.href} draggable={false}>
        {card.title}
      </a>
      <span className="marginalia flex flex-wrap gap-x-3 gap-y-1">
        <span>#{card.id}</span>
        {card.sender ? <span className="break-words">{card.sender}</span> : null}
        <Timestamp value={card.createdAt} />
      </span>
      <select
        className="field-boxed w-full"
        aria-label={`„${card.title}“ verschieben`}
        value={card.stage}
        disabled={busy}
        onChange={(e) => onMove(e.target.value as Stage)}
      >
        {STAGES.map((s) => (
          <option key={s.id} value={s.id}>
            {s.label}
          </option>
        ))}
      </select>
    </li>
  );
}
