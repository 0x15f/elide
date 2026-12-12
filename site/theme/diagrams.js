// Renders ```mermaid blocks with the site palette, and re-renders when the theme changes.
(() => {
  if (!window.mermaid) return;
  const root = document.documentElement;
  const blocks = [...document.querySelectorAll('pre.mermaid')];
  blocks.forEach((el) => { el.dataset.source = el.textContent; });

  const isDark = () =>
    root.dataset.theme ? root.dataset.theme === 'dark' : matchMedia('(prefers-color-scheme: dark)').matches;

  const palette = (dark) => dark
    ? { bg: '#17191e', fg: '#ecebe6', line: '#5a5d66', muted: '#b4b3ad', node: '#1d2026', alt: '#23262d' }
    : { bg: '#ffffff', fg: '#16171b', line: '#a9a59b', muted: '#4a4c55', node: '#ffffff', alt: '#f2f0ea' };

  let token = 0;
  async function render() {
    const mine = ++token;
    const c = palette(isDark());
    window.mermaid.initialize({
      startOnLoad: false,
      securityLevel: 'strict',
      theme: 'base',
      fontFamily: getComputedStyle(document.body).fontFamily,
      flowchart: { curve: 'basis', padding: 14, nodeSpacing: 36, rankSpacing: 44, htmlLabels: true },
      themeVariables: {
        fontSize: '14px',
        background: c.bg,
        primaryColor: c.node,
        primaryTextColor: c.fg,
        primaryBorderColor: c.line,
        secondaryColor: c.alt,
        tertiaryColor: c.alt,
        lineColor: c.line,
        textColor: c.fg,
        edgeLabelBackground: c.bg,
        clusterBkg: c.alt,
        clusterBorder: c.line,
      },
    });
    for (const [i, el] of blocks.entries()) {
      try {
        const { svg } = await window.mermaid.render(`diagram-${i}-${mine}`, el.dataset.source);
        if (mine !== token) return;
        el.innerHTML = svg;
        el.dataset.rendered = '';
      } catch (e) {
        el.textContent = el.dataset.source;
        console.error(e);
      }
    }
  }

  render();
  new MutationObserver(render).observe(root, { attributes: true, attributeFilter: ['data-theme'] });
  matchMedia('(prefers-color-scheme: dark)').addEventListener('change', render);
})();
