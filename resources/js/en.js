export const services = [
 ['Custom software','Replace a spreadsheet or manual process with an application built around your work.','Internal dashboards, customer portals, mobile apps and desktop software.'],
 ['Websites & stores','Launch a fast, accessible website or improve the one you already have.','Website design, WordPress and Drupal development, online storefronts, checkout repairs and plugin development.'],
 ['Repairs & upgrades','Get a broken feature working again or bring an older application up to date.','Bug diagnosis, performance testing, legacy migrations, database optimization and regression checks.'],
 ['APIs & automation','Connect the tools you use and spend less time moving data between them.','API design, CRM integrations, automated reporting, AI assistants and document processing.'],
 ['Hosting & maintenance','Keep your website online, backed up and ready for updates.','Managed, reseller or customer-owned hosting, migrations, server administration, DNS, SSL, domain management and email setup.'],
 ['Consulting & support','Get a second opinion or an extra developer for your team.','Code reviews, architecture advice, database design, technical planning and ongoing feature development.']
]
export const technology = [
 ['Languages','PHP, Python, Java, C#, JavaScript, TypeScript, HTML5, CSS3'],
 ['Web development','Laravel, Symfony, CakePHP, CodeIgniter, Vue.js, React, Angular, Node.js, Bootstrap, Tailwind CSS'],
 ['Content & commerce','WordPress, Drupal, WooCommerce, Shopify, Magento'],
 ['Data','MySQL, MariaDB, PostgreSQL, SQL Server, SQLite, MongoDB, Redis'],
 ['Mobile & desktop','.NET, Flutter, React Native, Android, iOS, WinForms, WPF, Electron'],
 ['Infrastructure','AWS, Azure, Google Cloud, Linux, Windows Server, Apache, Nginx, Docker'],
 ['Integration & AI','REST, SOAP, GraphQL, webhooks, OpenAI, Anthropic, Google Gemini, local language models'],
 ['Automation & delivery','PowerShell, Bash, Selenium, Playwright, Git, GitHub, GitLab, CI/CD']
]
export const steps = [
 ['Meet','Bring an idea or show me what’s broken in a free 30-minute video call.'],
 ['Agree on a price','Review the scope, cost and milestones before work begins.'],
 ['Build together','See progress, test working features and give feedback.'],
 ['Take delivery','Get your files, a walkthrough and 90 days of bug-fix coverage.']
]
export const faq = [
 ['Can I bring a small problem?','Yes. A broken form or a single report is a good reason to reach out. The minimum charge is $25.'],
 ['When do I pay?', 'Projects up to $250 are payable on completion. For larger projects, the usual deposit is 30%, with agreed milestones where useful and the balance at completion. We can discuss alternatives.'],
 ['What does the warranty cover?', 'For 90 days after acceptance, I’ll fix defects in my work that prevent it from working as agreed. New requests, unrelated issues and problems caused by third-party changes are outside this coverage.'],
 ['Can we meet outside business hours?', 'Yes. Request a video call any day from 8 AM to 10 PM Eastern. Google Meet is the default, with Teams and Zoom available. I aim to respond within 24 hours.'],
 ['Who owns the code?', 'After final payment you own the custom code made for you. You receive rights to use included reusable components, which remain mine. Third-party licenses still apply.'],
 ['Can you keep my project confidential?', 'Projects are private by default. Mutual NDAs are available before our first conversation, and I can review yours. Public or anonymized portfolio use requires permission.'],
 ['Do you handle emergencies?', 'Subject to availability. A 50% rush surcharge may apply. We’ll agree on any extra cost before work starts.'],
 ['What if I need a refund?', 'Payments for work that hasn’t been performed are refundable. I review disputes about completed work individually.']
]
export const plans = [['Starter',2,95],['Essential',5,225],['Professional',10,400],['Business',20,750]]

const local = ['localhost','127.0.0.1'].includes(location.hostname)
export const projects = [
  { title: 'Shoreline Stack', stack: 'PHP · Laravel · Vue.js', url: '/', slug: 'shoreline-stack',
    description: 'Explore pricing, consultation requests and your private request history on this site.' },
  { title: 'Ember & Oak', stack: 'PHP · WordPress', slug: 'ember-oak', demo:'http://127.0.0.1:8171/',
    description: 'Browse a wood-fired dinner menu by course and try a simulated reservation with a custom WordPress theme and plugin.' },
  { title: 'StockFlow API', stack: 'Python · FastAPI', slug: 'stockflow-api', demo:'http://127.0.0.1:8172/docs',
    description: 'Use the interactive API to move stock between two locations. Shared sample data resets when the API restarts.' },
  { title: 'StockFlow Web', stack: 'PHP · Laravel · REST', slug: 'stockflow-web', demo:'http://127.0.0.1:8173/',
    description: 'Find a product, transfer units between warehouses and inspect the changes sent to the Python API.' }
].map(item=>({...item,url:item.url||(local?item.demo:null),download:local?'/downloads/'+item.slug+'.zip':null}))
export const testimonials = []
