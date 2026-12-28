import { useState } from "react";
import { Alert, Spinner, TabPanel, Tabs } from "@tracht-digital-labs/tds-shared/components";
import { useCachedJson } from "@tracht-digital-labs/tds-shared/data";
import NewsletterIssues from "./NewsletterIssues";
import NewsletterSubscribers from "./NewsletterSubscribers";

interface Blog {
  blog_key: string;
  name: string;
}

type View = "subscribers" | "issues";

const VIEWS = [
  ["subscribers", "Abonnenten"],
  ["issues", "Ausgaben"],
] as const;

/** The newsletter screen: pick a blog (if there is a choice), then subscribers or issues. */
export default function NewsletterPanel() {
  const query = useCachedJson<{ blogs: Blog[] }>("/newsletter/blogs");
  const blogs = query.data?.blogs ?? [];
  const [selected, setSelected] = useState<string | null>(null);
  const [view, setView] = useState<View>("subscribers");
  const blog = blogs.find((b) => b.blog_key === selected) ?? blogs[0];

  if (query.loading) return <p><Spinner /></p>;
  if (query.error && !blog) return <Alert>Blogs konnten nicht geladen werden ({query.error.message}).</Alert>;
  if (!blog) return <p className="tds-empty">Noch kein Blog verbunden. Blogs werden unter Einstellungen → Blog hinzugefügt.</p>;

  return (
    <div className="tds-stack">
      {blogs.length > 1 ? (
        <label className="tds-field-row">
          Blog
          <select className="field-boxed" value={blog.blog_key} onChange={(e) => setSelected(e.target.value)}>
            {blogs.map((b) => <option key={b.blog_key} value={b.blog_key}>{b.name}</option>)}
          </select>
        </label>
      ) : null}
      <Tabs<View> tabs={VIEWS} value={view} onChange={setView} label="Newsletter" idPrefix="newsletter" />
      {/* Kept mounted, so changing the tab neither loses a text nor stops a running send. */}
      <TabPanel idPrefix="newsletter" id="subscribers" active={view === "subscribers"}>
        <NewsletterSubscribers key={blog.blog_key} blogKey={blog.blog_key} />
      </TabPanel>
      <TabPanel idPrefix="newsletter" id="issues" active={view === "issues"}>
        <NewsletterIssues key={blog.blog_key} blogKey={blog.blog_key} />
      </TabPanel>
    </div>
  );
}
