<section class="dyws-storage" aria-labelledby="dyws-storage-title" data-storage-wizard>
  <h2 id="dyws-storage-title">Storage migration</h2>
  <details>
    <summary>Open migration wizard</summary>
    <ol class="dyws-storage-steps" aria-label="Migration steps">
      <li aria-current="step">Databases</li>
      <li>Differences</li>
      <li>Transfer preview</li>
      <li>Final checks</li>
    </ol>

    <div data-storage-step>
      <h3 tabindex="-1">Choose which database to copy</h3>
      <p>DYWS can compare every tenant and bundled plugin record in the current and alternate databases.</p>
      <label>Source and destination
        <select data-storage-direction>
          <option value="outgoing">Current database to alternate database</option>
          <option value="incoming">Alternate database to current database</option>
        </select>
      </label>
      <div class="dyws-actions"><button type="button" data-storage-action="compare">Compare databases</button></div>
    </div>

    <div data-storage-step hidden>
      <h3 tabindex="-1">Compare what’s stored</h3>
      <p data-storage-pair></p>
      <p data-storage-time></p>
      <label>Show tables
        <select data-storage-filter>
          <option value="differences">With differences</option>
          <option value="all">All tables</option>
        </select>
      </label>
      <div class="dyws-storage-table" tabindex="0" role="region" aria-label="Database comparison">
        <table role="table">
          <caption class="dyws-visually-hidden">Record counts by database table</caption>
          <thead role="rowgroup">
            <tr><th scope="col">Table</th><th scope="col">Source</th><th scope="col">Destination</th><th scope="col">Source only</th><th scope="col">Destination only</th><th scope="col">Match</th><th scope="col">Same ID, different data</th></tr>
          </thead>
          <tbody role="rowgroup" data-storage-tables></tbody>
        </table>
      </div>
      <p>Tables without a primary key are compared by their full record values. Counts include all tenants.</p>
      <div class="dyws-actions">
        <button type="button" class="dyws-secondary" data-storage-action="back">Back</button>
        <button type="button" class="dyws-secondary" data-storage-action="refresh">Refresh comparison</button>
        <button type="button" data-storage-action="next">Preview transfer</button>
      </div>
    </div>

    <div data-storage-step hidden>
      <h3 tabindex="-1">Preview the transfer</h3>
      <p data-storage-impact></p>
      <p>The transfer copies records into an empty destination, verifies their values and relationships, and keeps the source database intact. Catalog files, settings and saved PDFs remain in private storage.</p>
      <div class="dyws-actions">
        <button type="button" class="dyws-secondary" data-storage-action="back">Back</button>
        <button type="button" data-storage-action="check">Run final checks</button>
      </div>
    </div>

    <div data-storage-step hidden>
      <h3 tabindex="-1">Review the final checks</h3>
      <p data-storage-final-pair></p>
      <p data-storage-decision></p>
      <ul data-storage-checks aria-label="Preflight results"></ul>
      <ul data-storage-blockers hidden></ul>
      <div data-storage-instructions hidden>
        <p>Back up the databases and private files, then pause site traffic, payment workers and scheduled jobs. Run the migration from the server with the selected source configuration first.</p>
        <p><code>php server/migrate-storage.php SOURCE_CONFIG DESTINATION_CONFIG</code></p>
        <p>Check the reported counts and verify admin access on the destination before switching the site configuration.</p>
      </div>
      <div class="dyws-actions">
        <button type="button" class="dyws-secondary" data-storage-action="back">Back</button>
        <button type="button" data-storage-action="check">Recheck databases</button>
      </div>
    </div>
    <p data-storage-status role="status" aria-live="polite"></p>
  </details>
</section>
