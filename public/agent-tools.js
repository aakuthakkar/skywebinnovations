/* Progressive enhancement: register public read-only tools in supporting browsers. */
(() => {
  const context = document.modelContext || navigator.modelContext;
  if (!context || typeof context.registerTool !== 'function') return;
  const descriptions = {
    get_company_information: 'Get public information about Sky Web Innovations and contact links.',
    list_services: 'List current development and technical support services.',
    list_portfolio: 'List published portfolio examples.',
    get_quote_options: 'Get estimate and contact links, without submitting an inquiry.'
  };
  for (const [name, description] of Object.entries(descriptions)) {
    const tool = {
      name,
      description,
      inputSchema: { type: 'object', properties: {}, additionalProperties: false },
      annotations: { readOnlyHint: true },
      async execute() {
        const response = await fetch('/mcp', {
          method: 'POST',
          credentials: 'omit',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json, text/event-stream',
            'MCP-Protocol-Version': '2025-11-25'
          },
          body: JSON.stringify({ jsonrpc: '2.0', id: 1, method: 'tools/call', params: { name, arguments: {} } })
        });
        if (!response.ok) throw new Error('Company information is temporarily unavailable.');
        const result = await response.json();
        if (result.error || result.result?.isError) throw new Error('Company information is temporarily unavailable.');
        return result.result;
      }
    };
    try {
      Promise.resolve(context.registerTool(tool)).catch(() => {});
    } catch (_) {
      // The website remains fully functional in browsers without WebMCP support.
    }
  }
})();
