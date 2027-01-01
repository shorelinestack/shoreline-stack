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
const liveDemos = {
  'ember-oak': import.meta.env.VITE_EMBER_DEMO_URL || 'https://restaurant.shorelinestack.com/',
  'stockflow-api': 'https://api.shorelinestack.com/',
  'stockflow-web': 'https://inventory.shorelinestack.com/',
}
export const projects = [
  { title: 'Shoreline Stack', stack: 'PHP · Laravel · Vue.js', url: '/', slug: 'shoreline-stack',
    packageLabel:'Small business website',
    startingPrice:500,
    basePackage:'We’ll set up Laravel and build a mobile-friendly website with your services, pricing and a contact form.',
    pricingNote:'Need a client portal, project updates or online invoicing? We’ll include those options in your free estimate. Domain registration, hosting, premium licenses and payment processing fees are separate.',
    headline:'From first contact to final payment',
    story:'When a customer asks for a new website, the request starts in our inbox. We turn it into a project, send an estimate and share a working preview. The customer can approve the estimate, follow milestones and leave feedback right alongside the work.',
    followUp:'Our team manages the same project from an admin dashboard. When it’s time to bill, the invoice stays linked to the estimate and the work it covers. Even a warranty repair can show its full value, with a credit that brings the balance to zero.',
    summary:'We built our own studio platform to bring customers and developers together. A private client portal connects project updates, decisions and invoices to the original request.',
    features: [
      ['Application','PHP, Laravel, Vue.js & Inertia.js','We built the customer portal and admin dashboard with reusable Vue components. Laravel checks permissions and validates submissions, while Inertia connects each screen to the server.'],
      ['Deployment','CI/CD with GitHub Actions','We use automated tests, including database migrations and rollback checks. Each versioned release requires approval and uses restricted deployment credentials. Failed health checks trigger automatic rollback.'],
      ['AI assistance','Model Context Protocol (MCP)','We built a local MCP integration so an AI assistant can prepare and revise invoice drafts. A person reviews and sends the invoice. The assistant cannot send it or collect payment.'],
      ['Monitoring','Public status API','Our status page and API show the running version so customers can confirm which release is live.'],
      ['Customers','Individual & organization accounts','Customers can start as individuals and add company details later without losing their project history.'],
      ['Collaboration','Milestones, previews & feedback','Developers share progress, target dates and links to staging and production sites. Customers can review a preview and comment directly on the project.'],
      ['Billing','Estimates, invoices & credits','Customers can accept or decline estimates in the portal. Staff can itemize work and apply credits while keeping the original charges visible.'],
      ['Payments','Stripe Invoicing','Our sandbox integration lets us test the handoff from a project invoice to a Stripe-hosted payment page without charging a customer.'],
      ['Automation','REST API for invoice drafts','An authenticated, versioned API lets authorized tools look up projects and services, then create or revise draft invoices for review.'],
      ['Integrations','Stripe webhooks','Stripe sends payment updates back to the application. We verify the signature and store the event payload encrypted for later review.'],
      ['Data protection','MySQL & encrypted project notes','The hosted site uses MySQL for customer and project records. Laravel encrypts sensitive project notes before saving them, separate from shared comments.'],
      ['Account security','Email verification & two-factor authentication','Administrators can configure customer sign-in requirements, including email verification and one-time codes from an authenticator app.']
    ],
    walkthrough: ['Visit Pricing and change the loyalty period to see the monthly rates update.', 'Open a quote request and see how the form captures the scope of your project.', 'Sign in to the client portal to review your requests and any projects shared with you.'],
    description:'See how we built a client portal and admin dashboard to manage inquiries, project feedback, estimates and billing.' },
  { title: 'Ember & Oak', stack: 'PHP · MySQL · WordPress · Stripe', slug: 'ember-oak', demo:'http://127.0.0.1:8171/',
    packageLabel:'WordPress restaurant website',
    startingPrice:500,
    basePackage:'We’ll install and configure WordPress, then customize a mobile-friendly theme with your photos, hours, location and contact details.',
    pricingNote:'Want a custom theme, online reservations or pickup orders? We’ll price those features in your free estimate. Domain registration, hosting, premium licenses, photography and payment processing fees are separate.',
    headline:'From the kitchen to the guest’s screen',
    story:'We built a WordPress theme and two plugins around the way a restaurant runs. When a cook marks an order ready, the guest’s open receipt updates within seconds. At the host stand, even a pending reservation holds seats, so two parties can’t claim the same remaining seats.',
    summary: 'A custom WordPress restaurant site where guests can reserve a table or order dinner for pickup. Staff manage the menu, dining room and kitchen from one place.',
    features: [
      ['Language & database','PHP & MySQL','PHP handles reservations, menu changes and orders. WordPress supports MySQL for hosting, while the local demo uses SQLite.'],
      ['CMS','WordPress','Staff can update dishes, prices and photos in WordPress Admin using the built-in Media Library.'],
      ['Design','Custom WordPress theme','We built a responsive layout around Ember & Oak’s photography, with a filterable dinner menu, a reservation calendar and a cart that leads into order review.'],
      ['Custom plugins','Ember Menu & Shoreline Ordering','Ember Menu connects the menu, service hours and reservations. Shoreline Ordering tracks pickup tickets from checkout through preparation and collection.'],
      ['Payments','Stripe Checkout & webhooks','Stripe hosts the payment screen in sandbox mode. The ordering plugin verifies a signed payment event before releasing a paid order to the kitchen.'],
      ['Staff tools','Restaurant Manager','A separate dashboard lets staff handle daily tasks without opening WordPress Admin. Visitors get a private, one-hour preview with simulated payments.']
    ],
    walkthrough: ['Open Restaurant Manager and accept a sample pickup order. Mark it as cooking, then ready.', 'In Menu, change a price or mark a dish sold out and save it.', 'Select View My Preview to see the updated menu as a guest.'],
    description: 'Explore a custom WordPress theme, restaurant management plugins and online pickup orders with Stripe Checkout.' },
  { title: 'StockFlow API', stack: 'Python · FastAPI', slug: 'stockflow-api', demo:'http://127.0.0.1:8172/',
    packageLabel:'Inventory API',
    startingPrice:300,
    basePackage:'We’ll set up Python and FastAPI with API key access so your software can check product quantities through a read-only endpoint.',
    pricingNote:'Need product search, staff permissions or warehouse transfers? We’ll tailor your estimate to your workflow. Hosting, data migration, a dashboard and other integrations are separate.',
    headline:'One transfer, even if the network drops',
    story:'Imagine moving ten units and losing the connection before you see confirmation. We built the API to recognize a repeated request and return the original result. If the quantity changes on that retry, the API flags the conflict before any more stock moves.',
    summary: 'A Python inventory service that keeps two warehouses in sync. Try the same operations that power the StockFlow web dashboard and inspect the data behind each change.',
    features: [
      ['Backend','Python & FastAPI','REST endpoints handle product searches, inventory balances and stock movements. FastAPI validates requests and generates interactive API documentation.'],
      ['Access control','Bearer tokens','A viewer can inspect inventory. An operator can also move stock. The API checks permissions on each request.'],
      ['Database','SQLite','Each transfer updates both warehouses and records the movement in one transaction. Demo data lives in memory and resets on restart.'],
      ['Integration','REST & JSON','StockFlow Web calls the same endpoints as the playground. A unique request key prevents a retried transfer from moving inventory twice.']
    ],
    walkthrough: ['Sign in as a viewer and inspect a product balance.', 'Switch to operator and transfer stock to the other warehouse.', 'Compare the JSON response with the updated warehouse balances.'],
    description: 'Sign in as a viewer or operator, transfer stock between warehouses and inspect live API requests and responses.' },
  { title: 'StockFlow Web', stack: 'PHP · Laravel · REST', slug: 'stockflow-web', demo:'http://127.0.0.1:8173/',
    packageLabel:'Inventory dashboard',
    startingPrice:350,
    basePackage:'We’ll connect a Laravel dashboard to your existing compatible inventory API so your team can view stock levels in a browser.',
    pricingNote:'Want product search, warehouse comparisons or stock transfers? We’ll include those options in your free estimate. Building an API, migrating data and hosting are separate.',
    headline:'Two applications, one stock count',
    story:'We connected a PHP dashboard to a Python service so staff can move stock without working directly with API requests. A transfer made in the dashboard appears in the API playground because both read the same inventory.',
    summary: 'A Laravel dashboard for warehouse teams. Staff can find products and move stock through a familiar form while a separate Python service handles inventory.',
    features: [
      ['Backend','PHP & Laravel','Laravel manages the browser session and sends inventory requests to StockFlow API using a short-lived access token.'],
      ['Frontend','Blade','Server-rendered templates turn product data and warehouse balances into a searchable dashboard with transfer forms.'],
      ['Integration','Python, FastAPI & REST','The dashboard reads and writes stock through the API, so both demos share the same balances and movement history.'],
      ['Reliability','Duplicate transfer protection','Each form carries a unique movement ID. If the same request arrives twice, the API applies it once.']
    ],
    walkthrough: ['Find a product with stock available in one warehouse.', 'Transfer one unit and compare the two balances.', 'Open the StockFlow API demo to check the same product.'],
    description: 'Find a product, transfer units between warehouses and inspect the changes sent to the Python API.' }
].map(({demo, ...item}) => {
  const repo = 'https://github.com/shorelinestack/' + item.slug
  return {
    ...item,
    repo,
    url: item.url || (local ? demo : liveDemos[item.slug]),
    download: repo + '/archive/refs/heads/main.zip'
  }
})
export const testimonials = []
