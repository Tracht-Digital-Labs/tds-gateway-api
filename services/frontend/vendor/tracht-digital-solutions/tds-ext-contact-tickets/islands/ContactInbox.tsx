import { useCallback, useEffect, useMemo, useState, type ReactNode } from "react";
import { Alert, Spinner, StatusChip, toast } from "@tracht-digital-labs/tds-shared/components";
import {
  AnimatedItem,
  AnimatedList,
  Collapse,
  Presence,
  TabIndicator,
} from "@tracht-digital-labs/tds-shared/motion/react";
import { apiFetch, sendJson } from "@tracht-digital-labs/tds-shared/api";
import {
  GROUP_LABELS,
  groupMessages,
  type GroupKey,
  type Group,
} from "./grouping";
import Timestamp from "./Timestamp";

interface Message {
  id: number;
  name: string;
  email: string;
  company: string | null;
  subject: string | null;
  /** First ~160 characters of the body — the form collects no subject. */
  excerpt?: string | null;
  status: "new" | "backlog" | "in_progress" | "waiting" | "handled" | "spam";
  created_at: string;
}

interface Reply {
  id: number;
  body: string;
  sent_by: string | null;
  created_at: string;
}

interface MessageDetail extends Message {
  message: string;
  handled_at?: string | null;
  replies: Reply[];
}

/**
 * Never a bare relative path: the panel is a static site on its own host, so
 * `fetch("/contact/messages")` would hit the product host, get the SPA
 * fallback HTML with a 200, and end up in the catch below as an empty inbox.
 */

/** Sort options, in the order the select offers them. */
const SORTS: { value: string; dir: "asc" | "desc"; label: string }[] = [
  { value: "created_at", dir: "desc", label: "Neueste zuerst" },
  { value: "created_at", dir: "asc", label: "Älteste zuerst" },
  { value: "name", dir: "asc", label: "Name A–Z" },
  { value: "name", dir: "desc", label: "Name Z–A" },
  { value: "email", dir: "asc", label: "E-Mail A–Z" },
  { value: "company", dir: "asc", label: "Firma A–Z" },
  { value: "status", dir: "asc", label: "Status" },
];

const STATUS_CHIPS: { value: string; label: string }[] = [
  { value: "new", label: "Neu" },
  { value: "backlog", label: "Backlog" },
  { value: "in_progress", label: "In Bearbeitung" },
  { value: "waiting", label: "Wartet" },
  { value: "handled", label: "Erledigt" },
  { value: "spam", label: "Spam" },
  { value: "", label: "Alle" },
];

const STATUS_STYLES = {
  new: { label: "Neu", tone: "warning" },
  backlog: { label: "Backlog", tone: "neutral" },
  in_progress: { label: "In Bearbeitung", tone: "info" },
  waiting: { label: "Wartet", tone: "warning" },
  handled: { label: "Erledigt", tone: "success" },
  spam: { label: "Spam", tone: "danger" },
};

/** The request a notification links to (`/kontakt?id=42`), or null. */
function linkedId(): number | null {
  const id = Number(new URLSearchParams(window.location.search).get("id"));
  return Number.isInteger(id) && id > 0 ? id : null;
}

/** The board links its cards with `from=board`, so "back" returns there. */
function openedFromBoard(): boolean {
  return new URLSearchParams(window.location.search).get("from") === "board";
}

/** Drops `?id=` once the request is closed, so a reload shows the inbox. */
function clearLinkedId(): void {
  if (linkedId() === null) return;
  window.history.replaceState(window.history.state, "", window.location.pathname);
}

/**
 * Contact-form inbox: list + status filter + free-text search + sorting +
 * grouping, and the detail view (full body, reply history, email reply).
 *
 * Live: the shell's notification poller dispatches `tds:notification` for every
 * new request, so an inbox left open updates itself instead of going stale
 * behind a toast that says something arrived.
 */
export default function ContactInbox() {
  const [messages, setMessages] = useState<Message[] | null>(null);
  const [filter, setFilter] = useState<string>("new");
  const [search, setSearch] = useState("");
  const [query, setQuery] = useState(""); // debounced `search`
  const [sortIndex, setSortIndex] = useState(0);
  const [groupBy, setGroupBy] = useState<GroupKey>("");
  const [failed, setFailed] = useState(false);
  const [openId, setOpenId] = useState<number | null>(null);

  // In an effect, not as the initial state: the page is server-rendered, where
  // there is no URL to read, and the first client render has to match it.
  useEffect(() => setOpenId(linkedId()), []);

  // Debounce the search box so typing "mustermann" is one request, not eleven.
  useEffect(() => {
    const t = setTimeout(() => setQuery(search.trim()), 300);
    return () => clearTimeout(t);
  }, [search]);

  const sort = SORTS[sortIndex] ?? SORTS[0]!;

  const load = useCallback(async () => {
    const params = new URLSearchParams();
    if (filter) params.set("status", filter);
    if (query) params.set("q", query);
    params.set("sort", sort.value);
    params.set("dir", sort.dir);
    try {
      const res = await apiFetch(`/contact/messages?${params}`);
      if (!res.ok) {
        // A load failure is a persistent state, not a transient outcome, so it
        // belongs in the flow — and it must be distinguishable from "no
        // results", which is what an empty list used to render for both.
        setFailed(true);
        setMessages([]);
        return;
      }
      const data = await res.json();
      setFailed(false);
      setMessages(data.messages ?? []);
    } catch {
      setFailed(true);
      setMessages([]);
    }
  }, [filter, query, sort.value, sort.dir]);

  useEffect(() => {
    void load();
  }, [load]);

  // Live refresh. `load` is a useCallback over the CURRENT filter/search/sort,
  // so the reload keeps what the user is looking at — reloading under a
  // hardcoded filter would swap the list out from under the highlighted chip.
  useEffect(() => {
    const onNotification = (event: Event) => {
      const detail = (event as CustomEvent<{ module?: string }>).detail;
      if (detail?.module === "contact-tickets") void load();
    };
    window.addEventListener("tds:notification", onNotification);
    return () => window.removeEventListener("tds:notification", onNotification);
  }, [load]);

  const setStatus = async (m: Message, status: string) => {
    const res = await sendJson(`/contact/messages/${m.id}`, "PATCH", { status }).catch(() => null);
    if (res === null) {
      // apiFetch rejects when the request never reaches the API; uncaught, the
      // click did nothing and said nothing.
      toast.danger("Status konnte nicht geändert werden, die API ist nicht erreichbar.");
      return;
    }
    if (!res.ok) {
      // Never swallow the response: a 403 used to reload the list and leave the
      // row exactly where it was, which reads as "the click did nothing".
      toast.danger(`Status konnte nicht geändert werden (HTTP ${res.status}).`);
      return;
    }
    void load();
  };

  const groups = useMemo(
    () => groupMessages(messages ?? [], groupBy),
    [messages, groupBy],
  );

  // Plain JSX, not an inner component: a component defined in here would be a
  // NEW type on every render, remounting the list — and the search box would
  // lose focus on every keystroke.
  const inbox = (
    <div className="tds-stack">
      <div className="tds-toolbar">
        {STATUS_CHIPS.map((s) => (
          <button
            key={s.value || "all"}
            type="button"
            className={`chip tds-tab chip--${filter === s.value ? "info" : "neutral"}`}
            aria-pressed={filter === s.value}
            onClick={() => setFilter(s.value)}
          >
            {s.label}
            {filter === s.value ? <TabIndicator group="contact-status" /> : null}
          </button>
        ))}
      </div>

      {/* .tds-toolbar wraps; a hand-rolled flex row would push the group
          select off-screen on a phone, where body{overflow-x:hidden} CLIPS it
          rather than revealing a scrollbar. */}
      <div className="tds-toolbar">
        <label className="tds-field-row">
          Suche
          <input
            className="field-boxed"
            type="search"
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="Name, E-Mail, Firma, Betreff …"
          />
        </label>
        <label className="tds-field-row">
          Sortierung
          <select
            className="field-boxed"
            value={String(sortIndex)}
            onChange={(e) => setSortIndex(Number(e.target.value))}
          >
            {SORTS.map((s, i) => (
              <option key={`${s.value}-${s.dir}`} value={i}>
                {s.label}
              </option>
            ))}
          </select>
        </label>
        <label className="tds-field-row">
          Gruppieren
          <select
            className="field-boxed"
            value={groupBy}
            onChange={(e) => setGroupBy(e.target.value as GroupKey)}
          >
            {(Object.keys(GROUP_LABELS) as GroupKey[]).map((key) => (
              <option key={key || "none"} value={key}>
                {GROUP_LABELS[key]}
              </option>
            ))}
          </select>
        </label>
      </div>

      {failed ? (
        <Alert>
          Anfragen konnten nicht geladen werden.
        </Alert>
      ) : null}

      {messages === null ? (
        <p>
          <Spinner />
        </p>
      ) : messages.length === 0 ? (
        <p className="tds-empty">
          {failed ? "Keine Daten." : query ? "Keine Treffer." : "Keine Anfragen."}
        </p>
      ) : (
        groups.map((group) => (
          <GroupSection key={group.key} group={group} grouped={groupBy !== ""}>
            {/* A row triaged out of the current filter fades out and the rest
                close the gap, instead of the list jumping under the cursor. */}
            <AnimatedList className="tds-list">
              {group.items.map((m) => (
                <Row key={m.id} message={m} onOpen={() => setOpenId(m.id)} onStatus={setStatus} />
              ))}
            </AnimatedList>
          </GroupSection>
        ))
      )}
    </div>
  );

  // Inbox ↔ one message: cross-faded in place rather than swapped in a frame.
  return (
    <Presence view={openId === null ? "inbox" : `message-${openId}`}>
      {openId !== null ? (
        <MessageView
          id={openId}
          onBack={() => {
            setOpenId(null);
            clearLinkedId();
            void load();
          }}
        />
      ) : (
        inbox
      )}
    </Presence>
  );
}

function GroupSection({
  group,
  grouped,
  children,
}: {
  group: Group<Message>;
  grouped: boolean;
  children: ReactNode;
}) {
  if (!grouped) return <>{children}</>;
  return (
    <section className="tds-stack tds-stack--tight">
      <h3 className="tds-row">
        <span>{group.label}</span>
        <span className="chip chip--neutral">{group.items.length}</span>
        {/* Ten gmx.de addresses are ten unrelated people. Without this the
            heading reads exactly like one company writing in ten times. */}
        {group.freemail ? <span className="chip chip--warning">Freemail</span> : null}
      </h3>
      {children}
    </section>
  );
}

function Row({
  message: m,
  onOpen,
  onStatus,
}: {
  message: Message;
  onOpen: () => void;
  onStatus: (m: Message, status: string) => void;
}) {
  // The public form collects no subject, so the excerpt is what makes a row
  // triageable without opening it.
  const secondary = m.subject || m.excerpt || null;
  return (
    <AnimatedItem className="tds-list__row">
      <div className="tds-stack tds-stack--tight w-full">
        <div className="tds-row tds-row--between">
          <span className="tds-row">
            <button type="button" className="btn btn-ghost" onClick={onOpen}>
              {m.name}
            </button>
            <StatusChip status={m.status} map={STATUS_STYLES} />
          </span>
          <span className="tds-toolbar">
            {m.status !== "handled" ? (
              <button type="button" className="btn btn-ghost" onClick={() => onStatus(m, "handled")}>
                Erledigt
              </button>
            ) : null}
            {m.status !== "spam" ? (
              <button type="button" className="btn btn-danger" onClick={() => onStatus(m, "spam")}>
                Spam
              </button>
            ) : null}
          </span>
        </div>
        {secondary ? <p className="m-0 break-words">{secondary}</p> : null}
        <div className="marginalia flex flex-wrap gap-x-5 gap-y-1">
          <Timestamp label="Eingegangen" value={m.created_at} />
          {m.company ? <span>{m.company}</span> : null}
          <a className="underline" href={`mailto:${m.email}`}>{m.email}</a>
        </div>
      </div>
    </AnimatedItem>
  );
}

/** Who wrote and when. A value the request does not carry takes no space. */
function Facts({ message: m }: { message: MessageDetail }) {
  return (
    <dl className="tds-card grid gap-x-6 gap-y-3 p-4 sm:grid-cols-2 lg:grid-cols-3">
      <Fact label="Name">{m.name}</Fact>
      <Fact label="Firma">{m.company}</Fact>
      <Fact label="E-Mail">
        <a className="underline" href={`mailto:${m.email}`}>{m.email}</a>
      </Fact>
      <Fact label="Eingegangen">{m.created_at ? <Timestamp value={m.created_at} /> : null}</Fact>
      <Fact label="Bearbeitet">{m.handled_at ? <Timestamp value={m.handled_at} /> : null}</Fact>
    </dl>
  );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
  if (!children) return null;
  return (
    <div className="min-w-0">
      <dt className="marginalia">{label}</dt>
      <dd className="m-0 break-words">{children}</dd>
    </div>
  );
}

function MessageView({ id, onBack }: { id: number; onBack: () => void }) {
  const [msg, setMsg] = useState<MessageDetail | null>(null);
  const [loadFailed, setLoadFailed] = useState(false);
  const [reply, setReply] = useState("");
  const [status, setStatus] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  const load = () =>
    apiFetch(`/contact/messages/${id}`)
      .then((r) => (r.ok ? r.json() : Promise.reject(new Error(String(r.status)))))
      .then((d) => {
        setMsg(d);
        setLoadFailed(false);
      })
      .catch(() => setLoadFailed(true));

  useEffect(() => {
    void load();
  }, [id]);

  const send = async () => {
    if (reply.trim().length < 2) {
      setStatus("Antwort darf nicht leer sein.");
      return;
    }
    setBusy(true);
    setStatus(null);
    const res = await sendJson(`/contact/messages/${id}/reply`, "POST", { body: reply }).catch(() => null);
    setBusy(false);
    if (res === null) {
      // The typed reply stays in the box for another attempt.
      toast.danger("Antwort konnte nicht gesendet werden, die API ist nicht erreichbar.");
      return;
    }
    if (res.ok) {
      setReply("");
      toast.success("Antwort gesendet.");
      setStatus(null);
      void load();
    } else if (res.status === 503) {
      setStatus("E-Mail-Versand ist nicht konfiguriert.");
    } else {
      toast.danger(`Antwort konnte nicht gesendet werden (HTTP ${res.status}).`);
    }
  };

  return (
    <div className="tds-stack tds-stack--loose">
      <div>
        {openedFromBoard() ? (
          <a className="btn btn-ghost" href="/board">
            ← Zum Board
          </a>
        ) : (
          <button type="button" className="btn btn-ghost" onClick={onBack}>
            ← Posteingang
          </button>
        )}
      </div>
      {loadFailed ? (
        // Used to sit on "Wird geladen …" forever on a failed load.
        <Alert>
          Anfrage konnte nicht geladen werden.
        </Alert>
      ) : msg === null ? (
        <p>
          <Spinner />
        </p>
      ) : (
        <>
          <header className="tds-row tds-row--between">
            <h2 className="text-xl font-semibold">{msg.subject || "Ohne Betreff"}</h2>
            <StatusChip status={msg.status} map={STATUS_STYLES} />
          </header>

          <Facts message={msg} />

          <section className="tds-stack tds-stack--tight">
            <h3 className="font-semibold">Nachricht</h3>
            <p className="whitespace-pre-wrap break-words">{msg.message}</p>
          </section>

          {msg.replies.length > 0 ? (
            <div className="tds-stack">
              <h3 className="font-semibold">Gesendete Antworten</h3>
              {/* A reply just sent slides into the thread. */}
              <AnimatedList className="tds-thread">
                {msg.replies.map((r) => (
                  <AnimatedItem key={r.id} className="tds-thread__item tds-thread__item--own">
                    <header className="tds-row marginalia">
                      <span>{r.sent_by ?? "Admin"}</span>
                      <Timestamp value={r.created_at} />
                    </header>
                    <p className="whitespace-pre-wrap">{r.body}</p>
                  </AnimatedItem>
                ))}
              </AnimatedList>
            </div>
          ) : null}

          <div className="tds-compose">
            <h3 className="font-semibold">Antworten</h3>
            <textarea
              className="field-boxed"
              value={reply}
              onChange={(e) => setReply(e.target.value)}
              rows={8}
              placeholder={`Antwort an ${msg.name} …`}
            />
            {/* Validation and the "email not configured" hint stay here —
                the first names something to fix in the box above it, the second
                something an operator has to go and set. */}
            <Collapse open={Boolean(status)}>
              <Alert>
                {status}
              </Alert>
            </Collapse>
            <div className="tds-compose__actions">
              <button
                type="button"
                className="btn btn-primary"
                onClick={send}
                disabled={busy}
                aria-busy={busy}
              >
                {busy ? <Spinner size="sm" /> : null}
                Antwort senden
              </button>
            </div>
          </div>
        </>
      )}
    </div>
  );
}
