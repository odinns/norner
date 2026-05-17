import { access, readFile } from 'node:fs/promises';
import { join } from 'node:path';
import { fileURLToPath } from 'node:url';
import { dirname } from 'node:path';

const root = join(dirname(fileURLToPath(import.meta.url)), '..', '..');
const outputDir = join(root, 'docs', 'site');
const skillsDir = join(root, '.agents', 'skills');

const requiredFiles = [
  'index.html',
  'assets/site.css',
  'assets/site.js',
  'assets/brand/norner-mark.svg',
  'assets/brand/norner-logo.svg',
  'assets/brand/favicon.svg',
];

const checks = [];

const assert = (condition, message) => {
  checks.push({ ok: Boolean(condition), message });
};

const run = async () => {
  await Promise.all(requiredFiles.map((file) => access(join(outputDir, file))));

  const html = await readFile(join(outputDir, 'index.html'), 'utf8');
  const css = await readFile(join(outputDir, 'assets', 'site.css'), 'utf8');
  const js = await readFile(join(outputDir, 'assets', 'site.js'), 'utf8');
  const muninnSkill = await readFile(join(skillsDir, 'muninn-biography', 'SKILL.md'), 'utf8');
  const huginnSkill = await readFile(join(skillsDir, 'huginn-wiki-runtime', 'SKILL.md'), 'utf8');
  const mimirSkill = await readFile(join(skillsDir, 'mimir-site-publisher', 'SKILL.md'), 'utf8');

  assert(html.includes('href="/norner/assets/site.css?v='), 'CSS uses the GitHub Pages base path.');
  assert(html.includes('src="/norner/assets/site.js?v='), 'JS uses the GitHub Pages base path.');
  assert(html.includes('href="/norner/assets/brand/favicon.svg"'), 'Favicon uses the GitHub Pages base path.');
  assert(html.includes('href="#sources"') && html.includes('id="sources"'), 'Navigation anchor for sources exists.');
  assert(html.includes('href="#uses"') && html.includes('id="uses"'), 'Navigation anchor for uses exists.');
  assert(html.includes('href="#audience"') && html.includes('id="audience"'), 'Navigation anchor for audience exists.');
  assert(html.includes('href="#layers"') && html.includes('id="layers"'), 'Navigation anchor for layers exists.');
  assert(html.includes('<a class="nav-link" href="#skills">Skills</a>'), 'Navigation has one Skills link to Skills.');
  assert(!html.includes('<a class="nav-link" href="#huginn">Huginn</a>'), 'Huginn is not a separate nav item.');
  assert(!html.includes('<a class="nav-link" href="#mimir">Mimir</a>'), 'Mimir is not a separate nav item.');
  assert(html.includes('id="muninn"') && html.includes('id="huginn"') && html.includes('id="mimir"'), 'Skill sections still exist.');
  assert(html.includes('href="#pipeline"') && html.includes('id="pipeline"'), 'Navigation anchor for pipeline exists.');
  assert(html.includes('href="#skills"') && html.includes('id="skills"'), 'Navigation anchor for skills exists.');
  assert(html.includes('href="#evidence"') && html.includes('id="evidence"'), 'Navigation anchor for evidence exists.');
  assert(html.includes('href="#proof"') && html.includes('id="proof"'), 'Navigation anchor for proof exists.');
  assert(html.includes('href="#boundaries"') && html.includes('id="boundaries"'), 'Navigation anchor for boundaries exists.');
  assert(html.includes('https://github.com/odinns/norner'), 'External links point to the GitHub repo.');
  assert(html.includes('evidence-first memory system'), 'Norner positioning copy is present.');
  assert(html.includes('What this is for.'), 'Use cases section copy is present.');
  assert(html.includes('Who this is for.'), 'Audience section copy is present.');
  assert(html.includes('Norner is not for normal consumer clicking.'), 'Audience section excludes generic consumer users.');
  assert(html.includes('request their archives, backups, exports, and API access'), 'Audience section names archive access work.');
  assert(html.includes('family, friends, partners, and spouses'), 'Audience section includes technically assisted close relationships.');
  assert(html.includes('LLM-WIKI'), 'LLM-WIKI inspiration is present.');
  assert(html.includes('The receipts are public. The diary is not.'), 'Proof section copy is present.');
  assert(html.includes('Muninn - partial - agent led'), 'Muninn layer is marked as partial and agent-led.');
  assert(html.includes('Huginn - agent skill'), 'Huginn layer is marked as an agent skill.');
  assert(html.includes('Mimir - agent skill'), 'Mimir layer is marked as an agent skill.');
  assert(!html.includes('planned / agent-led'), 'No agent skill is still labelled planned.');
  assert(html.includes('Muninn reads bounded Norner evidence and turns it into biography-facing structure.'), 'Muninn detail section is present.');
  assert(html.includes('Huginn adapts the LLM-WIKI runtime pattern for Norner.'), 'Huginn detail section is present.');
  assert(html.includes('Mimir turns supported outputs into static presentation layers.'), 'Mimir detail section is present.');
  assert(html.includes('generate a personal memory pack'), 'Use cases mention the personal memory pack.');
  assert(html.includes('deterministic personal memory pack'), 'Huginn section mentions the deterministic memory pack.');
  assert(html.includes('MacBook Contacts'), 'Sources mention MacBook Contacts.');
  assert(html.includes('php artisan import:contacts &lt;AddressBook-v22.abcddb&gt;'), 'Pipeline includes the contacts import command.');
  assert(html.includes('phone numbers and email addresses can resolve to known people'), 'Pipeline explains contacts normalization.');
  assert(html.includes('php artisan huginn:personal-memory-pack --jsonl'), 'Pipeline includes the memory pack command.');
  assert(html.includes('without mixing it into canonical source search'), 'Site preserves the memory pack search boundary.');
  assert(html.includes('unsupported story smoothing'), 'Muninn guardrail copy is present.');
  assert(html.includes('generic trait sludge'), 'Huginn guardrail copy is present.');
  assert(html.includes('presentation is not source truth'), 'Mimir guardrail copy is present.');
  assert(!html.includes('Heimdallr'), 'Retired access-layer name is absent from generated site HTML.');
  assert(html.indexOf('Huginn - agent skill') < html.indexOf('Mimir - agent skill'), 'Huginn appears before Mimir.');
  assert(html.includes('MySQL is canonical'), 'Storage boundary copy is present.');
  assert(!html.includes('data-thread-field'), 'Thread field canvas is absent.');
  assert(!html.includes('class="terminal'), 'Terminal visual blocks are absent.');
  assert(!html.includes('terminal-stack'), 'Hero terminal visualization is absent.');
  assert(!html.includes('repo-map-graphic'), 'Hero map visualization is absent.');
  assert(!html.includes('feature-visual') && !html.includes('feature-box'), 'Feature visualizations are absent.');
  assert(!html.includes('pipeline-visual'), 'Pipeline visualization is absent.');
  assert(!html.includes('agent-visual'), 'Agent visualization is absent.');
  assert(!html.includes('handoff-visual'), 'Handoff visualization is absent.');
  assert(!html.includes('boundary-visual'), 'Boundary visualization is absent.');
  assert(!html.includes('cta-visual'), 'CTA visualization is absent.');
  assert(!html.includes('card-sigil'), 'Card sigil decoration is absent.');
  assert(!html.includes('step-marker') && !html.includes('step-rail'), 'Pipeline step decoration is absent.');
  assert(!html.includes('frame-placeholder'), 'Showcase frame placeholders are absent.');
  assert(css.includes('@media (prefers-reduced-motion: reduce)'), 'Reduced-motion CSS is present.');
  assert(!css.includes('thread-field'), 'Thread field CSS is absent.');
  assert(!css.includes('terminal-stack') && !css.includes('.terminal '), 'Terminal visualization CSS is absent.');
  assert(!css.includes('repo-map-graphic'), 'Hero map CSS is absent.');
  assert(!css.includes('pipeline-visual'), 'Pipeline visualization CSS is absent.');
  assert(!css.includes('agent-visual') && !css.includes('handoff-visual'), 'Agent and handoff visualization CSS is absent.');
  assert(!css.includes('frame-placeholder'), 'Showcase placeholder CSS is absent.');
  assert(js.includes('prefers-reduced-motion: reduce'), 'Reduced-motion JS guard is present.');
  assert(!js.includes('drawThreadField'), 'Thread field script is absent.');
  assert(!js.includes('targetFrameDuration'), 'Thread field throttling code is absent.');
  assert(!js.includes('document.hidden'), 'Thread field visibility polling is absent.');
  assert(!html.includes('{{'), 'Generated HTML has no leftover template tokens.');
  assert(!html.includes('Gjallr') && !html.includes('/gjallr/'), 'Gjallr copy and paths are gone.');
  assert(muninnSkill.includes('name: muninn-biography'), 'Muninn skill has a valid name.');
  assert(muninnSkill.includes('description:') && muninnSkill.includes('bounded Norner evidence'), 'Muninn skill has concrete trigger language.');
  assert(muninnSkill.includes('Source Access Rules'), 'Muninn skill defines source access rules.');
  assert(muninnSkill.includes('Forbidden Behavior'), 'Muninn skill defines forbidden behavior.');
  assert(muninnSkill.includes('Output Expectations'), 'Muninn skill defines output expectations.');
  assert(huginnSkill.includes('name: huginn-wiki-runtime'), 'Huginn skill has a valid name.');
  assert(huginnSkill.includes('LLM-WIKI'), 'Huginn skill keeps the LLM-WIKI runtime pattern.');
  assert(huginnSkill.includes('Source Access Rules'), 'Huginn skill defines source access rules.');
  assert(huginnSkill.includes('Forbidden Behavior'), 'Huginn skill defines forbidden behavior.');
  assert(huginnSkill.includes('Output Expectations'), 'Huginn skill defines output expectations.');
  assert(mimirSkill.includes('name: mimir-site-publisher'), 'Mimir skill has a valid name.');
  assert(mimirSkill.includes('template-driven'), 'Mimir skill has concrete trigger language.');
  assert(mimirSkill.includes('Source Access Rules'), 'Mimir skill defines source access rules.');
  assert(mimirSkill.includes('Forbidden Behavior'), 'Mimir skill defines forbidden behavior.');
  assert(mimirSkill.includes('Output Expectations'), 'Mimir skill defines output expectations.');

  const failed = checks.filter((check) => !check.ok);

  checks.forEach((check) => {
    console.log(`${check.ok ? 'ok' : 'fail'} - ${check.message}`);
  });

  if (failed.length > 0) {
    process.exitCode = 1;
  }
};

run().catch((error) => {
  console.error(error);
  process.exitCode = 1;
});
