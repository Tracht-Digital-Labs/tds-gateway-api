import { defineExtension } from "@tracht-digital-labs/tds-frontend-contract";

/**
 * Blog-CMS extension — multi-blog post management, ported from tds-content-api's
 * blog_post model. Edits blog posts (title/excerpt/body/draft/publish per slug ×
 * language); the static blogs fetch published posts at build time. "1:n blogs":
 * a `blog` registry lets one panel manage several blogs; posts are scoped to a
 * blog. `blog:read`/`blog:write` gate it (admins bypass).
 */
export default defineExtension({
  id: "blog-cms",
  name: "Blog-CMS",
  version: "0.1.0",
  permissions: [
    { id: "blog:read", label: "Blog-Beiträge ansehen", group: "blog-cms" },
    { id: "blog:write", label: "Blog-Beiträge bearbeiten", group: "blog-cms" },
    { id: "newsletter:read", label: "Newsletter und Abonnenten ansehen", group: "blog-cms" },
    { id: "newsletter:write", label: "Newsletter versenden, Abonnenten austragen", group: "blog-cms" },
  ],
  nav: [
    {
      id: "blog-cms",
      label: "Blog",
      href: "/blog",
      icon: "book-open",
      group: "content",
      order: 10,
      permission: "blog:read",
    },
    {
      id: "blog-cms-newsletter",
      label: "Newsletter",
      href: "/newsletter",
      icon: "inbox",
      group: "content",
      order: 11,
      permission: "newsletter:read",
    },
  ],
  widgets: [
    {
      id: "blog-cms-posts",
      title: "Blog-Beiträge",
      island: "@tracht-digital-labs/tds-ext-blog-cms/widgets/Widget.astro",
      size: "sm",
      permission: "blog:read",
      dataEndpoint: "/blog/summary",
      order: 40,
    },
  ],
  settings: [
    {
      id: "blog-cms",
      label: "Blog",
      island: "@tracht-digital-labs/tds-ext-blog-cms/islands/Settings.astro",
      order: 50,
    },
  ],
  routes: [
    {
      pattern: "/blog",
      entrypoint: "@tracht-digital-labs/tds-ext-blog-cms/pages/Index.astro",
      permission: "blog:read",
    },
    {
      pattern: "/newsletter",
      entrypoint: "@tracht-digital-labs/tds-ext-blog-cms/pages/Newsletter.astro",
      permission: "newsletter:read",
    },
  ],
  i18n: {
    de: { "blog.title": "Blog", "blog.posts": "Beiträge" },
    en: { "blog.title": "Blog CMS", "blog.posts": "Posts" },
  },
});
