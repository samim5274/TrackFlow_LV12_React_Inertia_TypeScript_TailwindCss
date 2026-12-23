# TrackFlow — সম্পূর্ণ বাংলা ব্যবহার নির্দেশিকা

TrackFlow একটি self-hosted server-side event tracking প্ল্যাটফর্ম। এটি আপনার website-এর event সংগ্রহ করে, যাচাই করে এবং Meta, Google Ads, TikTok, Snapchat বা আপনার নিজের webhook-এ পাঠায়।

**প্রযুক্তি:** Laravel 12 · PHP 8.3+ · React 19 · TypeScript · Inertia · Tailwind CSS 4 · MySQL 8

**এই নির্দেশিকা কার জন্য:** যিনি programmer নন, তিনিও যেন ধাপে ধাপে TrackFlow বসাতে, চালাতে ও সমস্যা সমাধান করতে পারেন। একই নির্দেশিকার PDF: [TrackFlow_User_Guide_BN.pdf](TrackFlow_User_Guide_BN.pdf)। ইংরেজি প্রযুক্তিগত নথির সূচি: [docs/OVERVIEW.md](docs/OVERVIEW.md)।

**লেখার নিয়ম:** Dashboard-এর button ও ঘরের নাম **মোটা অক্ষরে** হুবহু ইংরেজিতে লেখা (বাংলা dashboard-এও ক্রম একই)। `track.example.com`, `shop.example.com`, `YOUR_SECRET_KEY`, `PUBLIC_SITE_ID` ও `203.0.113.7` নমুনা; নিজের মান বসান। ছবিগুলোর তথ্য নমুনা।

> [!WARNING]
> শুরু করার আগে তিনটি কথা মনে রাখুন। (1) Owner account না বানানো পর্যন্ত TrackFlow-তে login লাগে না; আগে [23.1](#s-23-1) ও [Security Settings](#ch-14) দেখুন। (2) Meta, Google, TikTok ও Snapchat-এ সফল live delivery এখনো যাচাই হয়নি; [1.7](#s-1-7) দেখুন। (3) হাসপাতাল বা স্বাস্থ্যসেবার website হলে আগে [অধ্যায় 15](#ch-15) পড়ুন।

<a id="toc"></a>

## সূচিপত্র

- **[অধ্যায় 1 — TrackFlow পরিচিতি](#ch-1)**
  - [1.1 TrackFlow কী?](#s-1-1)
  - [1.2 Server-Side Tracking কী?](#s-1-2)
  - [1.3 Browser Tracking ও Server-Side Tracking-এর পার্থক্য](#s-1-3)
  - [1.4 কেন TrackFlow ব্যবহার করবেন?](#s-1-4)
  - [1.5 TrackFlow কীভাবে কাজ করে?](#s-1-5)
  - [1.6 কোন ধরনের website ব্যবহার করতে পারবে?](#s-1-6)
  - [1.7 সমর্থিত প্ল্যাটফর্ম ও বর্তমান অবস্থা](#s-1-7)
  - [1.8 গুরুত্বপূর্ণ শব্দ](#s-1-8)
- **[অধ্যায় 2 — System Requirements](#ch-2)**
  - [2.1 প্রয়োজনীয় সফটওয়্যার](#s-2-1)
  - [2.2 PHP extension](#s-2-2)
  - [2.3 Web server, HTTPS ও server-এর ক্ষমতা](#s-2-3)
  - [2.4 Development ও Production-এর পার্থক্য](#s-2-4)
- **[অধ্যায় 3 — Installation ও প্রথমবারের Setup](#ch-3)**
  - [3.1 শুরু করার আগে](#s-3-1)
  - [3.2 Development installation, ধাপে ধাপে](#s-3-2)
  - [3.3 Frontend development mode](#s-3-3)
  - [3.4 একই network-এর অন্য কম্পিউটার থেকে খোলা](#s-3-4)
  - [3.5 Production: ফাইল ও configuration](#s-3-5)
  - [3.6 Production: nginx](#s-3-6)
  - [3.7 Production: HTTPS](#s-3-7)
  - [3.8 Production: Queue worker (Supervisor) ও Scheduler (cron)](#s-3-8)
  - [3.9 Production: Dashboard খোলার অনুমতি](#s-3-9)
  - [3.10 Redis setup (ঐচ্ছিক)](#s-3-10)
- **[অধ্যায় 4 — Dashboard পরিচিতি](#ch-4)**
  - [4.1 মেনুর গঠন](#s-4-1)
  - [4.2 Overview](#s-4-2)
  - [4.3 Analytics](#s-4-3)
  - [4.4 Event manager](#s-4-4)
  - [4.5 Event logs](#s-4-5)
  - [4.6 Failed events](#s-4-6)
  - [4.7 Queue](#s-4-7)
  - [4.8 Websites](#s-4-8)
  - [4.9 Integrations](#s-4-9)
  - [4.10 Pixels & credentials](#s-4-10)
  - [4.11 Event mapping, Tracking rules ও Test events](#s-4-11)
  - [4.12 API documentation](#s-4-12)
  - [4.13 Settings](#s-4-13)
- **[অধ্যায় 5 — Website Management](#ch-5)**
  - [5.1 নতুন website যোগ করা](#s-5-1)
  - [5.2 Website-এর বিস্তারিত পেজ](#s-5-2)
  - [5.3 সম্পাদনা, বন্ধ করা ও মোছা](#s-5-3)
  - [5.4 Public ID ও Secret key](#s-5-4)
  - [5.5 API key](#s-5-5)
  - [5.6 Allowed domains](#s-5-6)
  - [5.7 Tracking tab-এর প্রতিটি setting](#s-5-7)
  - [5.8 একাধিক website-এর উদাহরণ](#s-5-8)
- **[অধ্যায় 6 — Tracking Script Installation](#ch-6)**
  - [6.1 Snippet সংগ্রহ ও বসানো](#s-6-1)
  - [6.2 সাধারণ HTML](#s-6-2)
  - [6.3 WordPress](#s-6-3)
  - [6.4 Laravel](#s-6-4)
  - [6.5 React ও Vue](#s-6-5)
  - [6.6 SDK-এর method](#s-6-6)
  - [6.7 Script load হওয়ার আগে ডাকা](#s-6-7)
  - [6.8 HTML attribute দিয়ে track](#s-6-8)
  - [6.9 Installation যাচাই](#s-6-9)
- **[অধ্যায় 7 — Integrations ও Platform Configuration](#ch-7)**
  - [7.1 সব প্ল্যাটফর্মের সাধারণ ধাপ](#s-7-1)
  - [7.2 Meta Conversions API](#s-7-2)
  - [7.3 Google Ads](#s-7-3)
  - [7.4 TikTok Events API](#s-7-4)
  - [7.5 Snapchat Conversions API](#s-7-5)
  - [7.6 Custom Webhook](#s-7-6)
  - [7.7 Connection test-এ কী হয়](#s-7-7)
  - [7.8 Test events পেজ](#s-7-8)
- **[অধ্যায় 8 — Event Manager ও Event-এর ধারণা](#ch-8)**
  - [8.1 Event-এর ধরন](#s-8-1)
  - [8.2 12টি standard event](#s-8-2)
  - [8.3 Event-এর অংশ](#s-8-3)
  - [8.4 Event-এর জীবনচক্র ও status](#s-8-4)
  - [8.5 উদাহরণ](#s-8-5)
  - [8.6 একটি event সংগ্রহ বন্ধ করা](#s-8-6)
- **[অধ্যায় 9 — Event Mapping](#ch-9)**
  - [9.1 Mapping কী ও কেন](#s-9-1)
  - [9.2 Mapping না থাকলে কী হয়](#s-9-2)
  - [9.3 Mapping তৈরি, ধাপে ধাপে](#s-9-3)
  - [9.4 শর্ত (Conditions)](#s-9-4)
  - [9.5 Parameter, Value ও Currency mapping](#s-9-5)
  - [9.6 বাস্তব উদাহরণ](#s-9-6)
  - [9.7 কোন mapping কার্যকর হয়](#s-9-7)
  - [9.8 Preview দিয়ে পরীক্ষা](#s-9-8)
  - [9.9 Mapping কাজ না করলে](#s-9-9)
- **[অধ্যায় 10 — No-Code Tracking Rules](#ch-10)**
  - [10.1 Rule কী](#s-10-1)
  - [10.2 Rule তৈরি](#s-10-2)
  - [10.3 কখন চলবে (When)](#s-10-3)
  - [10.4 CSS selector, সহজ ভাষায়](#s-10-4)
  - [10.5 Rule-এর Parameters](#s-10-5)
  - [10.6 ব্যবহারিক উদাহরণ](#s-10-6)
  - [10.7 Rule পরীক্ষা](#s-10-7)
  - [10.8 সম্পাদনা, বন্ধ ও মোছা](#s-10-8)
- **[অধ্যায় 11 — Event Deduplication](#ch-11)**
  - [11.1 Duplicate কেন হয়](#s-11-1)
  - [11.2 নিয়মটি কী](#s-11-2)
  - [11.3 Purchase-এর সঠিক উদাহরণ](#s-11-3)
  - [11.4 যাচাই](#s-11-4)
  - [11.5 পেজে আগে থেকেই Meta Pixel থাকলে](#s-11-5)
  - [11.6 সাধারণ ভুল](#s-11-6)
- **[অধ্যায় 12 — Event Logs ও Failed Events](#ch-12)**
  - [12.1 Event logs পড়া](#s-12-1)
  - [12.2 খোঁজা, ছাঁকা ও export](#s-12-2)
  - [12.3 একটি event-এর বিস্তারিত](#s-12-3)
  - [12.4 সংবেদনশীল তথ্য আড়াল](#s-12-4)
  - [12.5 Delivery-র status ও স্বয়ংক্রিয় Retry](#s-12-5)
  - [12.6 Failed events উদ্ধার](#s-12-6)
  - [12.7 Retry ও Replay-এর পার্থক্য](#s-12-7)
  - [12.8 সাধারণ ত্রুটি](#s-12-8)
- **[অধ্যায় 13 — Analytics Dashboard](#ch-13)**
  - [13.1 সংখ্যাগুলোর অর্থ](#s-13-1)
  - [13.2 Chart](#s-13-2)
  - [13.3 Filter](#s-13-3)
  - [13.4 হিসাবের নিয়ম](#s-13-4)
- **[অধ্যায় 14 — Security Settings](#ch-14)**
  - [14.1 মূল কথা](#s-14-1)
  - [14.2 LAN only](#s-14-2)
  - [14.3 IP allowlist](#s-14-3)
  - [14.4 Access key](#s-14-4)
  - [14.5 Command দিয়ে access বদলানো](#s-14-5)
  - [14.6 Lockout থেকে উদ্ধার](#s-14-6)
  - [14.7 Cloudflare বা proxy-র পেছনে](#s-14-7)
  - [14.8 Dashboard আটকালে tracking বন্ধ হয় কি?](#s-14-8)
  - [14.9 Public API-র নিরাপত্তা](#s-14-9)
  - [14.10 Credential রক্ষা ও বদলানো (Rotation)](#s-14-10)
- **[অধ্যায় 15 — Privacy ও Healthcare Data Protection](#ch-15)**
  - [15.1 কেন এই অধ্যায় জরুরি](#s-15-1)
  - [15.2 Hash করলেই নিরাপদ নয়](#s-15-2)
  - [15.3 ঝুঁকির তালিকা](#s-15-3)
  - [15.4 TrackFlow কী সরায়, আর কী সরায় না](#s-15-4)
  - [15.5 হাসপাতালের জন্য প্রস্তাবিত নিরাপদ নীতি](#s-15-5)
  - [15.6 Consent (সম্মতি)](#s-15-6)
  - [15.7 তথ্য রাখার মেয়াদ](#s-15-7)
- **[অধ্যায় 16 — Queue ও Scheduler](#ch-16)**
  - [16.1 Queue কী, কেন লাগে](#s-16-1)
  - [16.2 Worker চালানো](#s-16-2)
  - [16.3 Worker restart](#s-16-3)
  - [16.4 পর্যবেক্ষণ ও Failed job](#s-16-4)
  - [16.5 Scheduler](#s-16-5)
  - [16.6 কোন queue driver?](#s-16-6)
- **[অধ্যায় 17 — Environment Configuration](#ch-17)**
  - [17.1 .env বদলানোর নিয়ম](#s-17-1)
  - [17.2 আবশ্যিক variable](#s-17-2)
  - [17.3 TrackFlow-এর নিজস্ব variable (সব ঐচ্ছিক)](#s-17-3)
  - [17.4 প্ল্যাটফর্মের ঠিকানা ও version (ঐচ্ছিক)](#s-17-4)
  - [17.5 Redis, session, log ও অন্যান্য (ঐচ্ছিক)](#s-17-5)
  - [17.6 Laravel-এর বাকি variable (সব ঐচ্ছিক)](#s-17-6)
  - [17.7 APP_KEY বদলানো](#s-17-7)
- **[অধ্যায় 18 — Database ও Backup](#ch-18)**
  - [18.1 Table-এর তালিকা](#s-18-1)
  - [18.2 সম্পর্ক](#s-18-2)
  - [18.3 Migration command](#s-18-3)
  - [18.4 Backup](#s-18-4)
  - [18.5 Restore](#s-18-5)
  - [18.6 মেয়াদ ও log পরিষ্কার](#s-18-6)
  - [18.7 Encryption ও backup-এর নিরাপত্তা](#s-18-7)
- **[অধ্যায় 19 — API Documentation](#ch-19)**
  - [19.1 Endpoint-এর তালিকা](#s-19-1)
  - [19.2 POST /api/v1/events](#s-19-2)
  - [19.3 GET /api/v1/events/{eventId}](#s-19-3)
  - [19.4 GET /api/v1/stats](#s-19-4)
  - [19.5 POST /api/v1/collect](#s-19-5)
  - [19.6 GET /api/v1/sites/{publicId}/config](#s-19-6)
  - [19.7 POST /api/v1/track/{publicId}](#s-19-7)
  - [19.8 Error code](#s-19-8)
- **[অধ্যায় 20 — Troubleshooting](#ch-20)**
  - [20.1 প্রথমে এই চারটি দেখুন](#s-20-1)
  - [20.2 Dashboard খোলে না](#s-20-2)
  - [20.3 "Access not allowed" (IP blocked)](#s-20-3)
  - [20.4 LAN-এর অন্য কম্পিউটার থেকে খোলে না](#s-20-4)
  - [20.5 Access key কাজ করে না](#s-20-5)
  - [20.6 সাদা পেজ বা design নেই (Vite)](#s-20-6)
  - [20.7 Tracking script load হয় না](#s-20-7)
  - [20.8 CORS error](#s-20-8)
  - [20.9 Website ID ভুল](#s-20-9)
  - [20.10 Domain যাচাই ব্যর্থ](#s-20-10)
  - [20.11 Event আসে না](#s-20-11)
  - [20.12 Queue কাজ করছে না](#s-20-12)
  - [20.13 Meta token অবৈধ](#s-20-13)
  - [20.14 Meta pixel-এর অনুমতি নেই](#s-20-14)
  - [20.15 Event দুবার গণনা হচ্ছে](#s-20-15)
  - [20.16 Mapping কাজ করছে না](#s-20-16)
  - [20.17 API timeout](#s-20-17)
  - [20.18 Redis সংযোগ ব্যর্থ](#s-20-18)
  - [20.19 Scheduler চলছে না](#s-20-19)
  - [20.20 Failed job জমছে](#s-20-20)
  - [20.21 Database migration সমস্যা](#s-20-21)
  - [20.22 Token "could not be decrypted" বা "MAC is invalid"](#s-20-22)
- **[অধ্যায় 21 — Daily Operations ও Maintenance](#ch-21)**
  - [21.1 প্রতিদিন (প্রায় 5 মিনিট)](#s-21-1)
  - [21.2 প্রতি সপ্তাহে](#s-21-2)
  - [21.3 প্রতি মাসে](#s-21-3)
  - [21.4 Application হালনাগাদ](#s-21-4)
  - [21.5 স্বয়ংক্রিয় সতর্কবার্তা](#s-21-5)
- **[অধ্যায় 22 — Glossary ও Quick Reference](#ch-22)**
  - [22.1 শব্দকোষ](#s-22-1)
  - [22.2 দরকারি command](#s-22-2)
  - [22.3 গুরুত্বপূর্ণ ঠিকানা ও ফাইল](#s-22-3)
  - [22.4 দ্রুত setup-এর তালিকা](#s-22-4)
  - [22.5 Production-এর আগে শেষ তালিকা](#s-22-5)
  - [22.6 যেসব সুবিধা বর্তমানে নেই](#s-22-6)
- **[অধ্যায় 23 — Login, গোপনীয়তা ও নতুন সুবিধা](#ch-23)**
  - [23.1 Login চালু করা](#s-23-1)
  - [23.2 হাসপাতালের জন্য Healthcare privacy mode](#s-23-2)
  - [23.3 যেসব পেজ কখনো track হবে না](#s-23-3)
  - [23.4 Consent banner](#s-23-4)
  - [23.5 একজন ব্যক্তির তথ্য খোঁজা ও মোছা](#s-23-5)
  - [23.6 সতর্কবার্তা (Alerts)](#s-23-6)
  - [23.7 স্বয়ংক্রিয় encrypted backup](#s-23-7)
  - [23.8 trackflow:doctor দিয়ে পরীক্ষা](#s-23-8)
  - [23.9 বাংলা dashboard](#s-23-9)
  - [23.10 বিজ্ঞাপনের খরচ ও ROAS](#s-23-10)
  - [23.11 Event quality](#s-23-11)
  - [23.12 Rule-এর নতুন নিয়ন্ত্রণ](#s-23-12)
  - [23.13 Webhook ও pixel-এর নতুন setting](#s-23-13)
  - [23.14 প্রতি website-এর নিজের timezone](#s-23-14)
  - [23.15 WordPress ও WooCommerce plugin](#s-23-15)
  - [23.16 Mobile app](#s-23-16)
  - [23.17 Version upgrade](#s-23-17)
  - [23.18 এই server কত event নিতে পারে](#s-23-18)

---

<a id="ch-1"></a>

## অধ্যায় 1 — TrackFlow পরিচিতি

<a id="s-1-1"></a>

### 1.1 TrackFlow কী?

TrackFlow একটি self-hosted **Server-Side Event Tracking** প্ল্যাটফর্ম। আপনার website-এ যা ঘটে (পেজ দেখা, ফোন নম্বরে ক্লিক, ফর্ম জমা, কেনাকাটা), TrackFlow সেগুলো **Event** হিসেবে গ্রহণ করে, যাচাই করে, নিজের database-এ রাখে এবং আপনার নির্ধারিত বিজ্ঞাপন প্ল্যাটফর্মে পাঠায়।

"Self-hosted" মানে সফটওয়্যারটি আপনার নিজের server-এ চলে। তথ্য কোথায় থাকবে এবং কোথায় যাবে, তা আপনি ঠিক করেন।

<a id="s-1-2"></a>

### 1.2 Server-Side Tracking কী?

সাধারণ tracking-এ visitor-এর browser সরাসরি Meta বা Google-কে তথ্য পাঠায়। Server-Side Tracking-এ তথ্য আগে আপনার server-এ আসে, তারপর server সেটি প্ল্যাটফর্মে পাঠায়।

**উদাহরণ:** একজন ক্রেতা ১,৪৯৯ টাকার পণ্য কিনলেন, কিন্তু ধন্যবাদ-পেজ খোলার আগেই browser বন্ধ করে দিলেন। শুধু browser tracking থাকলে বিক্রিটি হারিয়ে যেত। আপনার server যদি একই order TrackFlow-কে জানায়, তাহলে বিক্রিটি ঠিকই গণনা হবে।

<a id="s-1-3"></a>

### 1.3 Browser Tracking ও Server-Side Tracking-এর পার্থক্য

| বিষয় | শুধু Browser Tracking | TrackFlow-এর মাধ্যমে |
|---|---|---|
| তথ্যের পথ | Browser → প্ল্যাটফর্ম | Browser বা server → TrackFlow → প্ল্যাটফর্ম |
| Ad blocker-এর প্রভাব | বেশি | SDK-ও আটকাতে পারে; তবে server থেকে পাঠানো event আটকায় না |
| পাঠাতে ব্যর্থ হলে | সাধারণত হারিয়ে যায় | জমা থাকে, আবার চেষ্টা করা হয় |
| গোপন token | ব্যবহার করা যায় না | server-এ encrypted থাকে |
| কী পাঠানো হলো, দেখা যায়? | সীমিত | প্রতিটি event-এর payload ও উত্তর দেখা যায় |

<a id="s-1-4"></a>

### 1.4 কেন TrackFlow ব্যবহার করবেন?

- এক জায়গা থেকে একাধিক website ও একাধিক প্ল্যাটফর্ম পরিচালনা করা যায়।
- একই event দুবার এলে একবারই গণনা হয় (Deduplication)।
- সাময়িক সমস্যায় স্বয়ংক্রিয়ভাবে আবার চেষ্টা (Retry) হয়।
- Code না লিখেও button বা form track করা যায় (Tracking rules)।
- প্রতিটি ব্যর্থতার কারণ dashboard-এ দেখা যায়।

<a id="s-1-5"></a>

### 1.5 TrackFlow কীভাবে কাজ করে?

```text
Website (tracker.js)  ── POST /api/v1/collect ──┐
আপনার server          ── POST /api/v1/events ───┤
                                                ▼
                 যাচাই → সংবেদনশীল তথ্য বাদ → Database-এ সংরক্ষণ
                                                ▼
                 Queue: কোন pixel-এ যাবে, কী নামে যাবে (Mapping)
                                                ▼
                 Platform Adapter: প্রতিটি pixel-এর জন্য আলাদা payload
                                                ▼
                 Meta · Google Ads · TikTok · Snapchat · Webhook
                                                ▼
                 উত্তর → Log → Analytics (ব্যর্থ হলে Retry)
```

1. **গ্রহণ:** SDK বা আপনার server event পাঠায়।
2. **যাচাই:** event-এর নাম, ID, সময় ও domain পরীক্ষা হয়।
3. **সংরক্ষণ:** আগে database-এ লেখা হয়, তারপর অন্য কাজ। তাই queue বন্ধ থাকলেও event হারায় না।
4. **প্রক্রিয়াকরণ:** queue worker ঠিক করে কোন pixel event-টি পাবে।
5. **প্রেরণ:** প্রতিটি প্ল্যাটফর্মের নিয়মে email ও phone hash করে পাঠানো হয়।
6. **ফলাফল:** প্ল্যাটফর্মের উত্তর log-এ জমা হয় ও analytics হালনাগাদ হয়।

<a id="s-1-6"></a>

### 1.6 কোন ধরনের website ব্যবহার করতে পারবে?

যে website-এর HTML-এর `<head>` অংশে একটি `<script>` বসানো যায়, সেটিই ব্যবহার করতে পারবে: সাধারণ HTML, WordPress, Laravel, React, Vue ইত্যাদি। Script বসানো না গেলে আপনার server থেকে API ব্যবহার করুন ([অধ্যায় 19](#ch-19))।

Mobile app-এর জন্য আলাদা SDK **নেই**। App-এর backend থেকে API-তে event পাঠানো যায় ([23.16](#s-23-16)), তবে TikTok শুধু website event নেয় এবং Snapchat-এর app event সমর্থিত নয়।

<a id="s-1-7"></a>

### 1.7 সমর্থিত প্ল্যাটফর্ম ও বর্তমান অবস্থা

| প্ল্যাটফর্ম | Code | Mock test | আসল অ্যাকাউন্টে যাচাই |
|---|---|---|---|
| Meta Conversions API | সম্পূর্ণ | উত্তীর্ণ | **বাকি।** একটি আসল test event Meta পর্যন্ত পৌঁছেছিল, কিন্তু token-এর pixel access না থাকায় Meta তা গ্রহণ করেনি |
| Google Ads (Data Manager API) | সম্পূর্ণ | উত্তীর্ণ | **বাকি।** OAuth credential প্রয়োজন |
| TikTok Events API | সম্পূর্ণ | উত্তীর্ণ | **বাকি।** Payload-এর গঠন তৃতীয় পক্ষের নথি অনুযায়ী তৈরি; আগে test event দিয়ে মিলিয়ে নিন |
| Snapchat Conversions API v3 | সম্পূর্ণ | উত্তীর্ণ | **বাকি।** Token ও pixel প্রয়োজন |
| Custom Webhook | সম্পূর্ণ | উত্তীর্ণ | আপনার endpoint দিয়ে যাচাই করুন |

> [!WARNING]
> "Mock test উত্তীর্ণ" মানে নকল server-এর সঙ্গে পরীক্ষা সফল হয়েছে। এর অর্থ এই নয় যে আপনার আসল অ্যাকাউন্ট সংযুক্ত। **Test events** পেজ থেকে পাঠানো event প্ল্যাটফর্মের নিজের Events Manager-এ দেখা গেলে তবেই সংযোগ নিশ্চিত ধরুন।

<a id="s-1-8"></a>

### 1.8 গুরুত্বপূর্ণ শব্দ

| শব্দ | সহজ অর্থ |
|---|---|
| **Event** | Website-এ ঘটা একটি কাজ, যেমন `PageView` বা `Purchase` |
| **SDK** (`tracker.js`) | Website-এ বসানো ছোট script, যা event পাঠায় |
| **Integration** | একটি প্ল্যাটফর্মের একটি অ্যাকাউন্ট ও তার token |
| **Pixel** | সেই অ্যাকাউন্টের যে নির্দিষ্ট গন্তব্যে event যায় |
| **Delivery** | একটি event একটি pixel-এ পাঠানোর ঘটনা |
| **Mapping** | কোন event কোন প্ল্যাটফর্মে কী নামে যাবে, তার নিয়ম |
| **Payload** | পাঠানো তথ্যের পুরো প্যাকেট |
| **Queue / Worker** | কাজের সারি / যে process সারি থেকে কাজ নিয়ে সম্পন্ন করে |
| **Hash (SHA-256)** | তথ্যকে নির্দিষ্ট দৈর্ঘ্যের সংকেতে বদলানো। এটি পরিচয় পুরোপুরি মুছে দেয় না |

পূর্ণ তালিকা [অধ্যায় 22](#ch-22)-এ আছে।

---

<a id="ch-2"></a>

## অধ্যায় 2 — System Requirements

<a id="s-2-1"></a>

### 2.1 প্রয়োজনীয় সফটওয়্যার

| সফটওয়্যার | প্রয়োজনীয় version | যে version-এ পরীক্ষিত | কেন লাগে |
|---|---|---|---|
| PHP | 8.3 বা নতুন | 8.4.29 | মূল application |
| Laravel | 12 (project-এ অন্তর্ভুক্ত) | 12.78.0 | Framework; আলাদা install লাগে না |
| MySQL | 8 | 8.4.13 | তথ্য সংরক্ষণ |
| Composer | 2 | – | PHP package install |
| Node.js | 20.19+ অথবা 22.12+ | 24 | Dashboard build; Vite-এর শর্ত |
| npm | Node.js-এর সঙ্গে আসে | – | JavaScript package install |
| Redis | ঐচ্ছিক | – | বেশি traffic-এ দ্রুত queue ও cache |

<a id="s-2-2"></a>

### 2.2 PHP extension

| Extension | প্রয়োজন |
|---|---|
| `pdo_mysql` | MySQL সংযোগ |
| `curl` | প্ল্যাটফর্মে request পাঠানো |
| `openssl` | Token encryption |
| `mbstring`, `ctype`, `dom`, `fileinfo`, `filter`, `hash`, `pcre`, `session`, `tokenizer`, `xml` | Laravel-এর সাধারণ প্রয়োজন; বেশির ভাগ PHP-তে আগে থেকেই থাকে |
| `intl` | শুধু অ-ইংরেজি অক্ষরের domain-এর জন্য |
| `pdo_sqlite` | শুধু automated test চালাতে |
| `redis` | **লাগে না।** এটি না থাকলে TrackFlow নিজে থেকেই অন্তর্ভুক্ত `predis` ব্যবহার করে |

কী কী আছে দেখতে terminal-এ চালান:

```bash
php -v
php -m
composer check-platform-reqs
```

`composer check-platform-reqs`-এর প্রতিটি সারিতে `success` থাকা উচিত। `missing` থাকলে সেই extension install করুন।

<a id="s-2-3"></a>

### 2.3 Web server, HTTPS ও server-এর ক্ষমতা

- **Development:** `php artisan serve` যথেষ্ট।
- **Production:** nginx (বা Apache) ও PHP-FPM। নমুনা nginx configuration [অধ্যায় 3](#s-3-6)-এ আছে।
- **HTTPS:** production-এ কার্যত বাধ্যতামূলক। `https` website-এ `http` ঠিকানার script browser আটকে দেয়।
- **RAM/CPU:** এই project-এ ক্ষমতার পরিমাপ (load test) করা হয়নি, তাই নির্ভরযোগ্য সর্বনিম্ন সংখ্যা দেওয়া সম্ভব নয়। ছোট server দিয়ে শুরু করে **Queue** পেজের **Events in progress** ও server-এর ব্যবহার দেখে বাড়ান।

<a id="s-2-4"></a>

### 2.4 Development ও Production-এর পার্থক্য

| বিষয় | Development | Production |
|---|---|---|
| `APP_ENV` | `local` | `production` |
| `APP_DEBUG` | `true` | **অবশ্যই `false`** |
| Web server | `php artisan serve` | nginx + PHP-FPM |
| Frontend | `npm run dev` বা `npm run build` | শুধু `npm run build` |
| Queue worker | Terminal-এ `queue:work` | Supervisor |
| Scheduler | `schedule:work` | cron |
| Queue ও cache | `database` | `database` বা `redis` |

---

<a id="ch-3"></a>

## অধ্যায় 3 — Installation ও প্রথমবারের Setup

<a id="s-3-1"></a>

### 3.1 শুরু করার আগে

সব command **project folder-এর ভেতরে** terminal-এ চালাতে হবে, অর্থাৎ যে folder-এ `artisan` ফাইলটি আছে।

```bash
cd /path/to/TrackFlow
ls artisan
```

`artisan` লেখা এলে আপনি সঠিক folder-এ আছেন। `No such file` এলে path ভুল।

> [!NOTE]
> প্রথমে 3.2 অনুসরণ করে নিজের কম্পিউটারে চালিয়ে দেখুন। তারপর production-এর জন্য 3.5 থেকে 3.9 অনুসরণ করুন।

<a id="s-3-2"></a>

### 3.2 Development installation, ধাপে ধাপে

**ধাপ 1: PHP package install**

```bash
composer install
```

| | |
|---|---|
| কী করে | Laravel ও অন্যান্য PHP package `vendor/` folder-এ নামায় |
| সফল হলে | শেষে `Generating optimized autoload files` দেখা যায়, লাল error থাকে না |
| ব্যর্থ হলে | `requires ext-...` লেখা থাকলে সেই PHP extension install করে আবার চালান |

**ধাপ 2: JavaScript package install**

```bash
npm install
```

| | |
|---|---|
| কী করে | React, Vite ইত্যাদি `node_modules/`-এ নামায় |
| সফল হলে | `added ... packages` দেখা যায় |
| ব্যর্থ হলে | `node -v` দিয়ে version দেখুন; 20.19-এর কম হলে Node.js হালনাগাদ করুন |

**ধাপ 3: `.env` ফাইল তৈরি**

```bash
cp .env.example .env
```

| | |
|---|---|
| কী করে | Configuration-এর নমুনা থেকে আপনার নিজের `.env` বানায় |
| সফল হলে | কোনো লেখা আসে না; `ls -a` দিলে `.env` দেখা যায় |
| ব্যর্থ হলে | আপনি project folder-এ আছেন কি না দেখুন |

> [!WARNING]
> আগে থেকে `.env` থাকলে এই command **চালাবেন না**। পুরোনো `APP_KEY` মুছে গেলে সংরক্ষিত token আর পড়া যাবে না।

**ধাপ 4: `APP_KEY` তৈরি**

```bash
php artisan key:generate
```

| | |
|---|---|
| কী করে | Encryption key বানিয়ে `.env`-এ লেখে। এই key দিয়েই token ও ব্যক্তিগত তথ্য encrypt হয় |
| সফল হলে | `Application key set successfully.` |
| ব্যর্থ হলে | `.env` ফাইলে লেখার অনুমতি আছে কি না দেখুন |

`APP_KEY` নিরাপদ জায়গায় আলাদা করে রাখুন, যেমন password manager-এ।

**ধাপ 5: Database তৈরি**

MySQL-এ ঢুকুন: `mysql -u root -p`। তারপর নিচের লেখা চালান। `নিজের-শক্ত-password` বদলে নিন।

```sql
CREATE DATABASE trackflow CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'trackflow'@'localhost' IDENTIFIED BY 'নিজের-শক্ত-password';
GRANT ALL PRIVILEGES ON trackflow.* TO 'trackflow'@'localhost';
FLUSH PRIVILEGES;
EXIT;
```

এবার `.env` খুলে মিলিয়ে দিন:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=trackflow
DB_USERNAME=trackflow
DB_PASSWORD=নিজের-শক্ত-password
```

| | |
|---|---|
| কী করে | TrackFlow-এর জন্য আলাদা database ও user বানায় |
| সফল হলে | MySQL-এ প্রতিবার `Query OK` |
| ব্যর্থ হলে | `Access denied` এলে root password বা MySQL user-এর অনুমতি দেখুন |

**ধাপ 6: Table তৈরি (Migration)**

```bash
php artisan migrate --seed
```

| | |
|---|---|
| কী করে | সব table বানায় এবং শুধু একটি default business account যোগ করে। কোনো নকল event যোগ হয় না |
| সফল হলে | প্রতিটি migration-এর পাশে `DONE` |
| ব্যর্থ হলে | `Access denied` বা `Unknown database` এলে `.env`-এর `DB_*` মান দেখুন, তারপর `php artisan config:clear` |

**ধাপ 7: Dashboard build**

```bash
npm run build
```

| | |
|---|---|
| কী করে | `public/tracker.js` (SDK) ও dashboard-এর ফাইল (`public/build`) বানায় |
| সফল হলে | শেষে `built in ...` |
| ব্যর্থ হলে | `npm install` আবার চালান ও Node.js-এর version দেখুন |

**ধাপ 8: তিনটি process চালু করুন**

তিনটি আলাদা terminal খুলুন এবং তিনটিই খোলা রাখুন।

```bash
php artisan serve
```

```bash
php artisan queue:work
```

```bash
php artisan schedule:work
```

| Process | কী করে | না চললে | থামাতে |
|---|---|---|---|
| `serve` | `http://127.0.0.1:8000`-এ dashboard চালায় | Dashboard খোলে না | `Ctrl+C` |
| `queue:work` | Event প্ল্যাটফর্মে পাঠায় | Event জমা হয়, কিন্তু পাঠানো হয় না | `Ctrl+C` |
| `schedule:work` | হারানো কাজ উদ্ধার, analytics, পুরোনো তথ্য মোছা | এসব স্বয়ংক্রিয় কাজ বন্ধ থাকে | `Ctrl+C` |

`serve` চালাতে গিয়ে port ব্যস্ত থাকলে Laravel পরের port (8001) নেয়; terminal-এ দেখানো ঠিকানাটি ব্যবহার করুন।

**ধাপ 9: যাচাই**

1. Browser-এ `http://127.0.0.1:8000` খুলুন। **Overview** পেজ আসবে।
2. বাঁ পাশের **Queue** মেনুতে যান। **Queue worker** ও **Scheduler** দুটিতেই **Running** থাকা উচিত (চালু করার পর এক-দুই মিনিট লাগতে পারে)।

![Overview পেজ (নমুনা তথ্য)](docs/images/overview.png)

<a id="s-3-3"></a>

### 3.3 Frontend development mode

Dashboard-এর React code বদলালে `npm run dev` চালু রাখুন। এটি `public/hot` ফাইল বানায় এবং পরিবর্তন সঙ্গে সঙ্গে দেখায়। শুধু ব্যবহার করতে চাইলে এটি লাগে না; `npm run build` যথেষ্ট।

> [!NOTE]
> Vite configuration-এ শুধু `http://127.0.0.1:8000` অনুমোদিত। `npm run dev` চলা অবস্থায় `http://localhost:8000` দিয়ে খুললে পেজ সাদা দেখাতে পারে। `127.0.0.1` ব্যবহার করুন।

SDK-এর source (`resources/sdk/tracker.js`) বদলালে চালান:

```bash
npm run build:sdk
```

<a id="s-3-4"></a>

### 3.4 একই network-এর অন্য কম্পিউটার থেকে খোলা

`php artisan serve` সাধারণত শুধু নিজের কম্পিউটারে শোনে। LAN-এ খুলতে:

1. `npm run dev` চললে সেটি বন্ধ করুন এবং `public/hot` ফাইলটি আর নেই, নিশ্চিত করুন।
2. `npm run build` চালান।
3. চালান:

```bash
php artisan serve --host=0.0.0.0 --port=8000
```

4. অন্য কম্পিউটারে `http://আপনার-LAN-IP:8000` খুলুন। LAN IP জানতে Linux-এ `hostname -I`।

<a id="s-3-5"></a>

### 3.5 Production: ফাইল ও configuration

> [!NOTE]
> Project-এর `deploy/` folder-এ nginx, PHP-FPM, Supervisor, cron, logrotate ও `.env`-এর তৈরি নমুনা এবং একটি deploy script আছে। নিচের ধাপগুলো হাতে করার জন্য। শেষে `php artisan trackflow:doctor --production` চালান ([23.8](#s-23-8))।

**1. `.env` ঠিক করুন:**

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://track.example.com
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=database
CACHE_STORE=database
```

**2. Install ও build:**

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
```

| Command | কী করে | সফল হলে |
|---|---|---|
| `composer install --no-dev ...` | শুধু production package নামায় | error ছাড়া শেষ হয় |
| `npm ci` | `package-lock.json` অনুযায়ী হুবহু package নামায় | `added ... packages` |
| `npm run build` | SDK ও dashboard বানায় | `built in ...` |
| `php artisan migrate --force` | Production-এ migration চালায় | `DONE` অথবা `Nothing to migrate` |
| `php artisan optimize` | Config, route ও view cache করে | প্রতিটির পাশে `DONE` |

`php artisan optimize`-এর পর `.env` বদলালে **আবার** `php artisan optimize` ও `php artisan queue:restart` চালাতে হবে।

**3. `public/hot` মুছুন।** Server-এ এই ফাইল থাকলে পেজ development server খুঁজবে এবং design আসবে না।

```bash
rm -f public/hot
```

**4. File permission:** web server-এর user-কে `storage` ও `bootstrap/cache`-এ লেখার অনুমতি দিন। Ubuntu/Debian-এ user সাধারণত `www-data`।

```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
sudo chmod 640 .env
sudo chgrp www-data .env
```

ব্যর্থতার লক্ষণ: পেজে `500` ও log-এ `Permission denied`।

**5. Storage link:** `php artisan storage:link` **প্রয়োজন নেই**। TrackFlow কোনো ফাইল public storage থেকে দেখায় না।

<a id="s-3-6"></a>

### 3.6 Production: nginx

`track.example.com` ও `/var/www/trackflow` বদলে নিন। PHP version অনুযায়ী socket-এর নামও বদলাতে হতে পারে।

```nginx
server {
    listen 443 ssl http2;
    server_name track.example.com;
    root /var/www/trackflow/public;
    index index.php;
    client_max_body_size 1m;

    # certbot এখানে ssl_certificate ও ssl_certificate_key যোগ করে

    location = /tracker.js { add_header Cache-Control "public, max-age=3600"; }
    location / { try_files $uri /index.php?$query_string; }
    location ~ ^/index\.php$ {
        fastcgi_pass unix:/run/php/php8.4-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }
    location ~ /\.(?!well-known) { deny all; }
}
```

```bash
sudo nginx -t
sudo systemctl reload nginx
```

`nginx -t`-তে `test is successful` এলে তবেই reload করুন।

> [!WARNING]
> `root` অবশ্যই `public` folder হতে হবে। পুরো project folder দিলে `.env` ফাইল internet-এ প্রকাশ হয়ে যেতে পারে।

<a id="s-3-7"></a>

### 3.7 Production: HTTPS

Domain-এর DNS server-এর দিকে নির্দেশ করার পর Let's Encrypt-এর certbot দিয়ে:

```bash
sudo certbot --nginx -d track.example.com
```

সফল হলে `https://track.example.com/up` খুললে সবুজ health পেজ দেখা যাবে। `/up` ঠিকানাটি dashboard-এর নিরাপত্তার বাইরে, তাই যেকোনো জায়গা থেকে খোলে।

<a id="s-3-8"></a>

### 3.8 Production: Queue worker (Supervisor) ও Scheduler (cron)

`/etc/supervisor/conf.d/trackflow.conf` ফাইলে লিখুন:

```ini
[program:trackflow-worker]
command=php /var/www/trackflow/artisan queue:work --tries=3 --timeout=60 --max-time=3600
process_name=%(program_name)s_%(process_num)02d
numprocs=2
autostart=true
autorestart=true
stopwaitsecs=70
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/trackflow/storage/logs/worker.log
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status
```

`RUNNING` দেখালে সফল। `FATAL` হলে `storage/logs/worker.log` পড়ুন।

Scheduler-এর জন্য `sudo crontab -u www-data -e` খুলে এই এক লাইন যোগ করুন:

```bash
* * * * * cd /var/www/trackflow && php artisan schedule:run >> /dev/null 2>&1
```

<a id="s-3-9"></a>

### 3.9 Production: Dashboard খোলার অনুমতি

Dashboard শুরুতে শুধু **LAN only**। তাই public server-এ নিজের ঠিকানা অনুমোদন না করলে "Access not allowed" দেখাবে। নিজের public IP দিয়ে server-এ চালান:

```bash
php artisan trackflow:access allowlist --ip=203.0.113.7
```

Cloudflare বা load balancer ব্যবহার করলে আগে [14.7](#s-14-7) পড়ুন।

<a id="s-3-10"></a>

### 3.10 Redis setup (ঐচ্ছিক)

```bash
sudo apt install redis-server
redis-cli ping
```

`PONG` এলে Redis চলছে। এরপর `.env`-এ:

```dotenv
QUEUE_CONNECTION=redis
CACHE_STORE=redis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

তারপর `php artisan optimize` ও `php artisan queue:restart`। Queue বদলানোর আগে **Queue** পেজে **Waiting** ও **Delayed** শূন্য আছে কি না দেখুন; পুরোনো queue-তে থাকা কাজ নতুন queue-তে যায় না। Scheduler চালু থাকলে আটকে থাকা event পরে নিজে থেকেই উদ্ধার হয়।

---

<a id="ch-4"></a>

## অধ্যায় 4 — Dashboard পরিচিতি

<a id="s-4-1"></a>

### 4.1 মেনুর গঠন

Dashboard ইংরেজি ও বাংলা দুই ভাষায় চলে ([23.9](#s-23-9))। বাঁ পাশের মেনু তিন ভাগে বিভক্ত। মোবাইলে ওপরের মেনু icon চাপলে এটি খোলে।

| ভাগ | মেনু | ঠিকানা | কাজ |
|---|---|---|---|
| Monitor | **Overview** | `/` | এক নজরে সারসংক্ষেপ |
| Monitor | **Analytics** | `/analytics` | বিস্তারিত পরিসংখ্যান |
| Monitor | **Ad spend** | `/ad-spend` | বিজ্ঞাপনের খরচ ও ROAS |
| Monitor | **Event manager** | `/events` | কোন website কী event পাঠায়; চালু বা বন্ধ |
| Monitor | **Event logs** | `/logs` | প্রতিটি event-এর বিস্তারিত |
| Monitor | **Event quality** | `/quality` | Event কতটা সম্পূর্ণ |
| Monitor | **Failed events** | `/failed` | ব্যর্থ delivery ও Retry |
| Monitor | **Queue** | `/queue` | Worker ও Scheduler-এর অবস্থা |
| Configure | **Websites** | `/websites` | Website, domain, key, setting |
| Configure | **Integrations** | `/integrations` | প্ল্যাটফর্মের অ্যাকাউন্ট ও token |
| Configure | **Pixels & credentials** | `/pixels` | Pixel ও কোন website পাঠাবে |
| Configure | **Event mapping** | `/mappings` | Event-এর নাম বদল, শর্ত, parameter |
| Configure | **Tracking rules** | `/rules` | Code ছাড়া tracking |
| Configure | **Test events** | `/test-events` | পরীক্ষামূলক event |
| System | **Personal data** | `/privacy` | একজনের তথ্য খোঁজা ও মোছা |
| System | **Users** | `/users` | কে login করতে পারবে (owner) |
| System | **API documentation** | `/docs` | আপনার URL ও site ID বসানো API নির্দেশিকা |
| System | **Settings** | `/settings` | Dashboard access, system তথ্য, audit log |

মেনুর নিচে বর্তমান access mode (যেমন **LAN only**) ও light/dark theme-এর button থাকে। Access key চালু থাকলে **Lock** button-ও থাকে; চাপলে আবার key দিতে হবে। **Failed events**-এর পাশের লাল সংখ্যা মানে এতগুলো ব্যর্থতা আপনার মনোযোগ চাইছে।

<a id="s-4-2"></a>

### 4.2 Overview

**উদ্দেশ্য:** সব ঠিক চলছে কি না, এক পেজে দেখা।

| অংশ | কী দেখায় |
|---|---|
| **Finish setting up** | প্রথমবারের তিন ধাপ: **Add a website**, **Connect a platform**, **Install the snippet and receive an event**। সব শেষ হলে অংশটি চলে যায় |
| Filter | তারিখ, website, platform, event |
| আটটি সংখ্যা | [অধ্যায় 13](#ch-13)-এ ব্যাখ্যা আছে |
| Chart | **Events over time**, **Outcome**, **Deliveries by platform**, **Events by website**, **Event types** |
| **Recent events** | সর্বশেষ event; নামে চাপলে বিস্তারিত খোলে। **All events** চাপলে Event logs |

প্রতিটি chart-এর **Show table** চাপলে একই তথ্য table আকারে দেখা যায়।

**সাধারণ ভুল:** test event এখানে গণনা হয় না। Test event পাঠিয়ে সংখ্যা না বাড়লে সেটি স্বাভাবিক।

<a id="s-4-3"></a>

### 4.3 Analytics

Overview-এর সংখ্যার সঙ্গে **Conversions** chart ও **Platform performance** table যোগ হয়। বিস্তারিত [অধ্যায় 13](#ch-13)।

<a id="s-4-4"></a>

### 4.4 Event manager

**উদ্দেশ্য:** গত 30 দিনে কোন website কোন event পাঠিয়েছে, তা দেখা এবং অপ্রয়োজনীয় event সংগ্রহ বন্ধ করা।

| কলাম / button | অর্থ |
|---|---|
| **Events**, **Browser**, **Server** | মোট, browser থেকে আসা, server থেকে আসা |
| **Delivered**, **Failed** | সফল ও ব্যর্থ |
| **Last received** | শেষ কখন এসেছে |
| **Custom** চিহ্ন | নামটি TrackFlow-এর 12টি standard নামের বাইরে |
| **Collect** switch | বন্ধ করলে এই website থেকে event-টি আর সংরক্ষণ হয় না |

**সাধারণ ভুল:** শুধু একটি প্ল্যাটফর্মে পাঠানো বন্ধ করতে **Collect** বন্ধ করবেন না; তাতে event কোথাও থাকবে না। সেজন্য Event mapping-এ **Send to this platform** বন্ধ করুন।

<a id="s-4-5"></a>

### 4.5 Event logs

**উদ্দেশ্য:** প্রতিটি event ও প্ল্যাটফর্মের উত্তর দেখা। বিস্তারিত [অধ্যায় 12](#ch-12)।

![Event logs পেজ (নমুনা তথ্য)](docs/images/logs.png)

<a id="s-4-6"></a>

### 4.6 Failed events

**উদ্দেশ্য:** যেসব delivery প্ল্যাটফর্ম প্রত্যাখ্যান করেছে বা সব চেষ্টা শেষ হয়েছে, সেগুলো ঠিক করা। **Retry** আবার পাঠায়; **Dismiss** শুধু তালিকা থেকে সরায়, কিছু পাঠায় না। বিস্তারিত [12.6](#s-12-6)।

<a id="s-4-7"></a>

### 4.7 Queue

| অংশ | অর্থ |
|---|---|
| **Queue worker** | গত 90 সেকেন্ডে সাড়া দিলে **Running** |
| **Scheduler** | গত 3 মিনিটে চললে **Running** |
| **Events in progress** | এখনো শেষ হয়নি এমন event |
| **Deliveries waiting to retry** | আবার চেষ্টার অপেক্ষায় |
| **Queues** table | **Waiting**, **Delayed**, **Running** ও সবচেয়ে পুরোনো অপেক্ষমাণ কাজ |
| **Failed jobs** | Code বা system-এর ত্রুটিতে ভেঙে পড়া কাজ; **Retry** বা **Remove** |

পেজটি প্রতি 5 সেকেন্ডে নিজে থেকে হালনাগাদ হয়।

![Queue পেজ](docs/images/queue.png)

<a id="s-4-8"></a>

### 4.8 Websites

**উদ্দেশ্য:** website যোগ ও পরিচালনা। তালিকায় নাম বা domain দিয়ে খোঁজা, **Active/Inactive** দিয়ে ছাঁকা এবং সাজানো যায়। বিস্তারিত [অধ্যায় 5](#ch-5)।

<a id="s-4-9"></a>

### 4.9 Integrations

**উদ্দেশ্য:** প্ল্যাটফর্মের অ্যাকাউন্ট ও token রাখা।

| Button | কাজ |
|---|---|
| **Add integration** | নতুন অ্যাকাউন্ট যোগ |
| **Test connection** | Token পরীক্ষা |
| **Edit** | নাম বা token বদল। Token-এর ঘর খালি রাখলে পুরোনোটিই থাকে |
| **Disable / Enable** | এই অ্যাকাউন্টে পাঠানো বন্ধ বা চালু |
| **Error history** | সাম্প্রতিক ত্রুটি (থাকলে দেখা যায়) |
| **Delete** | Credential ও এর সব pixel মুছে যায়; event-এর ইতিহাস থাকে |

| চিহ্ন | অর্থ |
|---|---|
| **Not tested** | এখনো পরীক্ষা হয়নি |
| **Connected** | প্ল্যাটফর্ম পরীক্ষাটি গ্রহণ করেছে |
| **Not confirmed** | নিশ্চিত হওয়া যায়নি; test event পাঠান |
| **Connection failed** | Token বা ID ভুল; কার্ডে কারণ লেখা থাকে |

![Integrations পেজ (নমুনা অ্যাকাউন্ট)](docs/images/integrations.png)

<a id="s-4-10"></a>

### 4.10 Pixels & credentials

**উদ্দেশ্য:** pixel যোগ করা এবং কোন website তাতে event পাঠাবে তা ঠিক করা। **On** switch দিয়ে একটি pixel বন্ধ করা যায়, **Test** দিয়ে পরীক্ষা করা যায়।

| ঘর | অর্থ |
|---|---|
| **Account** | কোন integration-এর pixel। তৈরির পর বদলানো যায় না |
| **Name** | নিজের চেনার জন্য নাম |
| Pixel ID (নাম প্ল্যাটফর্ম অনুযায়ী বদলায়) | প্ল্যাটফর্ম থেকে পাওয়া ID |
| **Websites that send events here** | টিক দেওয়া website-এর event এখানে যাবে |
| **Mode** | **Production**: আসল conversion। **Test**: সব event পরীক্ষামূলক হিসেবে যায় |
| **Test event code** | Meta, TikTok ও Snapchat-এ Test mode-এর জন্য বাধ্যতামূলক |

**সাধারণ ভুল:** কোনো website-এ টিক না দেওয়া। তখন **None assigned** দেখায় এবং কিছুই পাঠানো হয় না।

![Add pixel](docs/images/add-pixel.png)

<a id="s-4-11"></a>

### 4.11 Event mapping, Tracking rules ও Test events

- **Event mapping:** [অধ্যায় 9](#ch-9)
- **Tracking rules:** [অধ্যায় 10](#ch-10)
- **Test events:** [7.8](#s-7-8)

<a id="s-4-12"></a>

### 4.12 API documentation

ওপরের তালিকা থেকে website বাছলে উদাহরণগুলোতে আপনার নিজের ঠিকানা ও public ID বসে যায়। Secret key কখনো বসানো হয় না।

<a id="s-4-13"></a>

### 4.13 Settings

| অংশ | কাজ |
|---|---|
| **Dashboard access** | কে dashboard খুলতে পারবে ([অধ্যায় 14](#ch-14)) |
| **System** | Environment, PHP, Laravel, Queue, Cache ইত্যাদির বর্তমান মান। শুধু দেখার জন্য; বদলাতে হয় `.env`-এ |
| **Audit log** | কে (login চালু থাকলে নামসহ), কোন ঠিকানা থেকে, কখন কী বদলেছেন। Server-এর command থেকে হলে `console` লেখা থাকে |
| **Alerts**, **Backups** | সতর্কবার্তা ও backup-এর অবস্থা ([23.6](#s-23-6), [23.7](#s-23-7)) |

![Settings পেজ](docs/images/settings.png)

---

<a id="ch-5"></a>

## অধ্যায় 5 — Website Management

<a id="s-5-1"></a>

### 5.1 নতুন website যোগ করা

1. **Websites** → **Add website** চাপুন।
2. ঘরগুলো পূরণ করুন (নিচের table)।
3. **Add website** চাপুন।
4. **Website secret key** লেখা একটি window আসবে। Key-টি copy করে password manager-এ রাখুন, তারপর **I have saved it** চাপুন।
5. Website-এর **Install** tab খুলবে।

| ঘর | কী লিখবেন | উদাহরণ | নিয়ম |
|---|---|---|---|
| **Name** | চেনার জন্য নাম | `Example Shop` | বাধ্যতামূলক |
| **URL** | Website-এর মূল ঠিকানা | `https://shop.example.com` | `https://` না লিখলে নিজে যোগ হয়। একই domain দুবার যোগ করা যায় না |
| **Timezone** | Website-এর সময় অঞ্চল | `Asia/Dhaka` | নিচের নোট দেখুন |
| **Default currency** | 3 অক্ষরের মুদ্রা কোড | `BDT` | Event-এ value আছে কিন্তু currency নেই, তখন ব্যবহৃত হয় |
| **Description** | নিজের নোট | – | ঐচ্ছিক |

![Add website](docs/images/add-website.png)

> [!WARNING]
> Secret key **একবারই** দেখানো হয়। হারিয়ে গেলে পুরোনোটি ফেরত পাওয়া যায় না; **Keys** tab থেকে নতুন বানাতে হবে।

> [!NOTE]
> **Timezone** ঘরটি বর্তমানে শুধু তথ্য হিসেবে সংরক্ষিত হয়। Analytics-এর দিনের হিসাব এটি দিয়ে **হয় না**; সেটি সব website-এর জন্য এক, `.env`-এর `TRACKFLOW_REPORTING_TIMEZONE` অনুযায়ী।

<a id="s-5-2"></a>

### 5.2 Website-এর বিস্তারিত পেজ

তালিকায় নামে চাপলে ছয়টি tab-এর পেজ খোলে।

| Tab | কী আছে |
|---|---|
| **Overview** | গত 7 দিনের সংখ্যা, যুক্ত pixel, সাম্প্রতিক event |
| **Install** | Snippet, `TrackFlow.track` ও server-এর উদাহরণ, শেষ event-এর সময় |
| **Domains** | অনুমোদিত domain ও মালিকানা যাচাই |
| **Tracking** | স্বয়ংক্রিয় tracking, consent, bot filter, attribution |
| **Keys** | Public ID, Secret key, API key |
| **Settings** | নাম, URL, currency, তথ্য রাখার মেয়াদ, website মোছা |

<a id="s-5-3"></a>

### 5.3 সম্পাদনা, বন্ধ করা ও মোছা

**সম্পাদনা:** **Settings** বা **Tracking** tab-এ বদল করে **Save changes** চাপুন। কিছু না বদলালে button নিষ্ক্রিয় থাকে।

**সাময়িক বন্ধ:** ওপরের ডান পাশে **Deactivate** চাপুন। এর সঙ্গে সঙ্গে নতুন event নেওয়া বন্ধ হয়; পুরোনো তথ্য থাকে। আবার চালু করতে **Activate**।

**মোছা:**

1. **Settings** tab-এর নিচে **Delete website** চাপুন।
2. নিশ্চিত করতে domain-টি হুবহু লিখুন।
3. **Delete** চাপুন।

> [!WARNING]
> Website মুছলে তার সব event, rule, mapping ও key স্থায়ীভাবে মুছে যায়। Pixel ও integration থাকে। ফেরত আনার একমাত্র উপায় database backup।

<a id="s-5-4"></a>

### 5.4 Public ID ও Secret key

| | Public ID | Secret key |
|---|---|---|
| দেখতে | UUID, যেমন `xxxxxxxx-xxxx-...` | `tfsk_` দিয়ে শুরু |
| গোপন? | না, snippet-এ থাকে | **হ্যাঁ, শুধু server-এ** |
| কাজ | Browser-এর event কোন website-এর, তা চেনায় | Server API-তে পরিচয় দেয় |
| **Regenerate** করলে | পুরোনো snippet সঙ্গে সঙ্গে কাজ বন্ধ করে; website-এ নতুন snippet বসাতে হয় | পুরোনো key ব্যবহার করা server সঙ্গে সঙ্গে প্রত্যাখ্যাত হয় |

<a id="s-5-5"></a>

### 5.5 API key

একাধিক system থাকলে প্রতিটির জন্য আলাদা API key বানান, যাতে একটি বাতিল করলে অন্যগুলো চলে।

1. **Keys** tab → **API keys**।
2. **Key name** দিন, যেমন `Shop backend`।
3. চাইলে **Expires** তারিখ দিন।
4. **Permissions** বাছুন: **Send events** (`events:write`), **Read event status** (`events:read`), **Read statistics** (`stats:read`)।
5. **Create key** চাপুন এবং `tfak_` দিয়ে শুরু key-টি সংরক্ষণ করুন।

বাতিল করতে **Revoke**। এটি ফেরানো যায় না।

<a id="s-5-6"></a>

### 5.6 Allowed domains

Browser থেকে শুধু তালিকাভুক্ত domain-এর event নেওয়া হয়। `www.example.com` ও `example.com` একই ধরা হয়।

**নতুন domain যোগ:**

1. **Domains** tab-এ **Add a domain** ঘরে লিখুন, যেমন `checkout.example.com`।
2. সব subdomain নিতে **Include subdomains** টিক দিন।
3. **Add domain** চাপুন।

**মালিকানা যাচাই (ঐচ্ছিক):** domain-এর নিচে **How to verify ownership** খুলে যেকোনো **একটি** করুন, তারপর **Verify** চাপুন।

| পদ্ধতি | কী করবেন |
|---|---|
| DNS | দেখানো `trackflow-verification=...` লেখাটি TXT record হিসেবে যোগ করুন |
| ফাইল | দেখানো token `https://domain/.well-known/trackflow-verification.txt` ঠিকানায় রাখুন |
| Meta tag | দেখানো `<meta ...>` home page-এর `<head>`-এ বসান |

মূল (**Main**) domain সরানো যায় না। সেটি বদলাতে **Settings** tab-এ URL বদলান।

<a id="s-5-7"></a>

### 5.7 Tracking tab-এর প্রতিটি setting

| Setting | শুরুর মান | অর্থ |
|---|---|---|
| **Page views** | চালু | প্রতিটি পেজে `PageView` |
| **Single-page app navigation** | চালু | Reload ছাড়া URL বদলালেও `PageView` |
| **Product views** | বন্ধ | পেজে structured product data (JSON-LD) থাকলে `ViewContent` |
| **Form submissions** | বন্ধ | `FormSubmit`; শুধু form-এর ID ও name যায়, লেখা পড়া হয় না |
| **Button clicks** | বন্ধ | `ButtonClick`; button-এর লেখা ও ID যায় |
| **Consent** | Not managed here | [15.6](#s-15-6) দেখুন |
| **First-party cookies** | চালু | Visitor, session ও campaign মনে রাখে |
| **Filter bots** | চালু | পরিচিত bot-এর event বাদ দেয় |
| **Accept verified domains only** | বন্ধ | চালুর **আগে** domain যাচাই করুন, নইলে browser event বন্ধ হয়ে যাবে |
| **Also fire the Meta Pixel on the page** | বন্ধ | পেজে `fbq` থাকলে একই event ID দিয়ে সেটিও চালায় |
| **Phone country code** | খালি | যেমন `880`। `01712...` লেখা নম্বরকে আন্তর্জাতিক রূপ দেয় |
| **Model** | Last touch | কোন campaign-এর কৃতিত্ব: শেষ (**Last touch**) না প্রথম (**First touch**) |
| **Window, days** | 30 | Campaign কত দিন মনে থাকবে (1–390) |
| **Collect UTM parameters** | চালু | `utm_source` ইত্যাদি |
| **Collect ad click IDs** | চালু | `fbclid`, `gclid`, `gbraid`, `wbraid`, `ttclid`, `ScCid` |

পরিবর্তন website-এ কার্যকর হতে প্রায় এক মিনিট লাগে; snippet বদলাতে হয় না।

<a id="s-5-8"></a>

### 5.8 একাধিক website-এর উদাহরণ

ধরুন আপনার দুটি দোকান আছে, কিন্তু একটিই Meta pixel।

1. `Shop A` (`https://shop-a.example.com`) ও `Shop B` (`https://shop-b.example.com`) আলাদা website হিসেবে যোগ করুন। প্রতিটি আলাদা snippet ও key পাবে।
2. **Pixels & credentials**-এ pixel-টির **Edit** খুলে দুটি website-ই টিক দিন।
3. আলাদা pixel চাইলে দুটি pixel বানিয়ে প্রতিটিতে একটি website টিক দিন।

এক website-এর key, event ও rule অন্য website-এর সঙ্গে মেশে না।

---

<a id="ch-6"></a>

## অধ্যায় 6 — Tracking Script Installation

<a id="s-6-1"></a>

### 6.1 Snippet সংগ্রহ ও বসানো

1. **Websites** → আপনার website → **Install** tab।
2. **1. Add the snippet** অংশে **Copy** চাপুন।
3. Website-এর **প্রতিটি পেজের** `<head>`-এর ভেতরে বসান।

```html
<script src="https://track.example.com/tracker.js" data-site-id="PUBLIC_SITE_ID" async></script>
```

> [!NOTE]
> Snippet-এ যে ঠিকানা থাকে, সেটি আপনি dashboard যে ঠিকানায় খুলেছেন তা-ই। `127.0.0.1` দিয়ে খুললে snippet-এও `127.0.0.1` আসবে এবং অন্যের browser-এ কাজ করবে না। Production-এ `.env`-এ `TRACKFLOW_PUBLIC_URL=https://track.example.com` দিন।

![Install tab](docs/images/install.png)

<a id="s-6-2"></a>

### 6.2 সাধারণ HTML

```html
<!doctype html>
<html lang="bn">
<head>
  <meta charset="utf-8">
  <title>আমার দোকান</title>
  <script src="https://track.example.com/tracker.js" data-site-id="PUBLIC_SITE_ID" async></script>
</head>
<body>...</body>
</html>
```

<a id="s-6-3"></a>

### 6.3 WordPress

**সহজ উপায়:** header-এ script যোগ করার যেকোনো plugin-এর "Header" ঘরে snippet বসান।

**Child theme-এর `functions.php` দিয়ে:**

```php
add_action('wp_head', function () {
    echo '<script src="https://track.example.com/tracker.js" data-site-id="PUBLIC_SITE_ID" async></script>';
});
```

Cache plugin থাকলে cache মুছুন। TrackFlow-এর নিজস্ব plugin-ও আছে, যা WooCommerce-এর বিক্রি server থেকে পাঠায়: [23.15](#s-23-15)।

<a id="s-6-4"></a>

### 6.4 Laravel

মূল layout-এ, যেমন `resources/views/layouts/app.blade.php`:

```html
<head>
    ...
    <script src="https://track.example.com/tracker.js" data-site-id="PUBLIC_SITE_ID" async></script>
</head>
```

Server থেকে Purchase পাঠানো (secret key `.env` ও `config/services.php`-এ রাখুন):

```php
use Illuminate\Support\Facades\Http;

Http::withToken(config('services.trackflow.secret'))
    ->timeout(5)
    ->post('https://track.example.com/api/v1/events', [
        'event_name' => 'Purchase',
        'event_id' => 'ORDER-'.$order->id,
        'event_source_url' => 'https://shop.example.com/thank-you',
        'user_data' => [
            'email' => $order->email,
            'client_ip_address' => $request->ip(),
            'client_user_agent' => $request->userAgent(),
        ],
        'custom_data' => ['value' => $order->total, 'currency' => 'BDT', 'order_id' => (string) $order->id],
    ]);
```

<a id="s-6-5"></a>

### 6.5 React ও Vue

Vite-ভিত্তিক React বা Vue project-এর মূল `index.html`-এর `<head>`-এ snippet বসান। Route বদলালে `PageView` নিজে থেকেই যায়, তাই router-এ আলাদা code লাগে না।

```js
// React
<button onClick={() => window.TrackFlow?.track('AddToCart', { value: 500, currency: 'BDT' })}>
  Add to cart
</button>
```

```js
// Vue 3
<script setup>
const addToCart = () => window.TrackFlow?.track('AddToCart', { value: 500, currency: 'BDT' });
</script>
<template><button @click="addToCart">Add to cart</button></template>
```

<a id="s-6-6"></a>

### 6.6 SDK-এর method

SDK-তে এই পাঁচটি method আছে। এর বাইরে `TrackFlow.push()` আছে, যা 6.7-এ ব্যাখ্যা করা হয়েছে।

**`TrackFlow.track(name, data, options)`**: একটি event পাঠায় এবং event ID ফেরত দেয়।

```js
TrackFlow.track('Purchase', {
    value: 1499,
    currency: 'BDT',
    order_id: 'ORDER-1001',
    contents: [{ id: 'SKU-1', quantity: 1, item_price: 1499 }]
}, { event_id: 'ORDER-1001' });
```

`Purchase`-এ `value` বাধ্যতামূলক। `event_id` না দিলে SDK নিজে বানায়।

**`TrackFlow.pageView(data)`**: `PageView` পাঠায়। **Page views** চালু থাকলে এটি ডাকবেন না, নইলে দুবার গণনা হবে।

**`TrackFlow.identify(data)`**: পরের event-গুলোতে পরিচয় যোগ করে। শুধু memory-তে থাকে; পেজ reload হলে আবার দিতে হয়।

```js
TrackFlow.identify({ email: 'buyer@example.com', phone: '01712345678', external_id: 'customer-42' });
TrackFlow.identify(null); // logout-এর সময় মুছে ফেলুন
```

> [!WARNING]
> হাসপাতাল বা স্বাস্থ্যসেবার website-এ `identify()` ব্যবহারের আগে [অধ্যায় 15](#ch-15) পড়ুন।

**`TrackFlow.consent(status)`**: visitor-এর সম্মতি জানায়, 180 দিন মনে রাখে।

```js
TrackFlow.consent('granted');
TrackFlow.consent('denied');   // অপেক্ষমাণ event ও tracking cookie মুছে যায়
TrackFlow.consent({ marketing: true, analytics: false });
```

Event পাঠানো বা না-পাঠানো নির্ভর করে `marketing`-এর ওপর। `analytics` মান শুধু event-এর সঙ্গে সংরক্ষিত হয়।

**`TrackFlow.setConfig(options)`**: শুধু এই পেজের জন্য setting বদলায়।

| Option | কাজ |
|---|---|
| `page_view`, `spa`, `forms`, `clicks`, `product_view` | `true` বা `false`; dashboard-এর setting-এর ওপর কার্যকর |
| `currency` | Value থাকলে default মুদ্রা |
| `debug` | `true` দিলে browser console-এ `[TrackFlow]` লেখা আসে |

<a id="s-6-7"></a>

### 6.7 Script load হওয়ার আগে ডাকা

Script `async`, তাই পেজের শুরুতে `TrackFlow.track` নাও থাকতে পারে। নিচের পদ্ধতি নিরাপদ:

```html
<script>
window.TrackFlow = window.TrackFlow || [];
TrackFlow.push(['setConfig', { debug: true }]);
TrackFlow.push(['track', 'Lead', { value: 500, currency: 'BDT' }]);
</script>
```

<a id="s-6-8"></a>

### 6.8 HTML attribute দিয়ে track

```html
<button data-tf-event="AddToCart" data-tf-value="500" data-tf-currency="BDT" data-tf-content-name="Blue Shirt">
  Add to cart
</button>

<div data-tf-ignore>এই অংশের click ও form track হবে না</div>
```

`data-tf-content-name` parameter হিসেবে `content_name` হয়ে যায়।

<a id="s-6-9"></a>

### 6.9 Installation যাচাই

1. Website-টি সাধারণ browser-এ খুলুন।
2. `F12` চেপে **Network** tab খুলুন, filter-এ `collect` লিখুন, পেজ reload করুন।
3. `collect` request-এর status `202` হওয়া উচিত।
4. Dashboard-এ **Install** tab reload করলে "Receiving events" দেখাবে এবং **Event logs**-এ `PageView` আসবে।

| যা দেখছেন | অর্থ | সমাধান |
|---|---|---|
| `tracker.js` 404 বা ব্লক | ঠিকানা ভুল বা SDK build হয়নি | `npm run build:sdk`; snippet-এর ঠিকানা দেখুন |
| `config` 404 | `data-site-id` ভুল বা website **Inactive** | Snippet আবার copy করুন |
| `collect` 403 | Domain অনুমোদিত নয় | **Domains** tab-এ যোগ করুন |
| `collect` 422 | Event-এর তথ্য ভুল | Response-এর `errors` পড়ুন |
| `collect` 202, `ignored` | Bot, consent বা বন্ধ event | Response-এর `reason` পড়ুন |
| কোনো `collect` নেই | Consent opt-in, ad blocker বা script নেই | Console-এ `TrackFlow.version` লিখে দেখুন; সংখ্যা এলে script চলছে |

Website-এ Content Security Policy থাকলে `script-src` ও `connect-src`-এ TrackFlow-এর ঠিকানা যোগ করুন।

SDK-এর পাঠানো ব্যর্থ হলে পেজ খোলা থাকা অবস্থায় মোট 5 বার পর্যন্ত চেষ্টা করে। Internet ছাড়া অবস্থায় পেজ বন্ধ করলে সেই event হারিয়ে যায়।

---

<a id="ch-7"></a>

## অধ্যায় 7 — Integrations ও Platform Configuration

<a id="s-7-1"></a>

### 7.1 সব প্ল্যাটফর্মের সাধারণ ধাপ

1. প্ল্যাটফর্ম থেকে token ও pixel ID সংগ্রহ করুন।
2. **Integrations** → **Add integration** → **Platform** বাছুন → token দিন → **Add integration**।
3. **Pixels & credentials** → **Add pixel** → ID দিন, website টিক দিন, **Mode** → **Test**।
4. **Test events** থেকে event পাঠান এবং প্ল্যাটফর্মের নিজের পেজে দেখুন।
5. ঠিক থাকলে pixel-এর **Mode** → **Production**।

সব integration-এ দুটি সাধারণ ঘর থাকে:

| ঘর | অর্থ |
|---|---|
| **Account name** | শুধু dashboard-এ দেখানোর নাম |
| **API version** | খালি রাখুন। তাহলে system-এর default ব্যবহার হবে। বদলাতে চাইলে `v25.0`-এর মতো লিখুন |

Token সংরক্ষণের পর আর পুরোটা দেখানো হয় না, শুধু শেষ 4 অক্ষর। Token বদলাতে **Edit** খুলে নতুনটি দিন।

> [!NOTE]
> প্ল্যাটফর্মগুলোর নিজস্ব পেজের মেনুর নাম সময়ে সময়ে বদলায়। নিচের নামগুলো হুবহু না মিললে কাছাকাছি নামটি খুঁজুন অথবা দেওয়া official link দেখুন।

<a id="s-7-2"></a>

### 7.2 Meta Conversions API

**অবস্থা:** সম্পূর্ণ তৈরি ও mock-এ পরীক্ষিত। সফল live delivery এখনো যাচাই হয়নি।

**Meta-তে যা করবেন:**

1. Meta Business অ্যাকাউন্টে [Events Manager](https://business.facebook.com/events_manager) খুলুন।
2. আপনার pixel (এখন **Dataset** বলা হয়) বাছুন, না থাকলে নতুন বানান। এর সংখ্যার ID-টি টুকে নিন।
3. **সেই একই dataset-এর** **Settings** → **Conversions API** → **Generate access token** চাপুন এবং token copy করুন।
4. **Test events** tab থেকে `TEST12345`-এর মতো code copy করুন।

**TrackFlow-তে:**

1. **Integrations** → **Add integration** → **Meta Conversions API**। **Access token** ঘরে token দিন।
2. **Pixels & credentials** → **Add pixel**:

| ঘর | কী দেবেন |
|---|---|
| **Pixel / Dataset ID** | শুধু সংখ্যা (5–25 অঙ্ক) |
| **Websites that send events here** | যে website-এর event যাবে |
| **Mode** | প্রথমে **Test** |
| **Test event code** | Test events tab-এর code |

3. **Test events** → event বাছুন → **Send test event**।
4. Meta-র **Test events** tab-এ event দেখা গেলে pixel-এর **Edit** খুলে **Mode** → **Production** → **Save changes**।

**Connection test-এর ফল:** Events Manager থেকে বানানো token অনেক সময় pixel-এর তথ্য *পড়তে* পারে না, কিন্তু event *পাঠাতে* পারে। তখন **Not confirmed** দেখায়। চূড়ান্ত প্রমাণ test event।

**কী পাঠানো হয়:** email, phone, নাম ইত্যাদি SHA-256 hash হয়ে যায়। IP, user agent, `fbp` ও `fbc` hash ছাড়া যায়; এটিই Meta-র নিয়ম। Test mode-এ `test_event_code` যোগ হয়।

> [!WARNING]
> Meta test code-সহ event-ও বিশ্লেষণে ব্যবহার করতে পারে। পরীক্ষায় আসল ক্রেতার তথ্য দেবেন না।

**সাধারণ ত্রুটি:**

| ত্রুটি | কারণ | সমাধান |
|---|---|---|
| Code `100`, "This token has no access to the pixel..." | Token অন্য pixel-এর, অথবা ID ভুল | ওই pixel-এর নিজের Settings থেকে নতুন token বানিয়ে **Edit**-এ দিন |
| Code `190` | Token বাতিল বা মেয়াদ শেষ | নতুন token দিন |
| `Meta requires client_user_agent for website events.` | Server event-এ user agent নেই | `client_user_agent` পাঠান |
| `Meta requires event_source_url for website events.` | পেজের URL নেই | `event_source_url` পাঠান |
| `Meta rejects events older than 7 days.` | পুরোনো event | Meta-তে পাঠানো সম্ভব নয় |

**Deduplication:** পেজে Meta Pixel-ও চললে [11.5](#s-11-5) দেখুন।

Official: <https://developers.facebook.com/docs/marketing-api/conversions-api/>

<a id="s-7-3"></a>

### 7.3 Google Ads

**অবস্থা:** সম্পূর্ণ তৈরি ও mock-এ পরীক্ষিত। Live যাচাই বাকি।

> [!NOTE]
> TrackFlow Google Ads API নয়, **Data Manager API** ব্যবহার করে। Google-এর নির্দেশনা অনুযায়ী 15 June 2026 থেকে নতুন integration-এ conversion upload-এর জন্য এটিই ব্যবহার করতে হয়। তাই **Developer token লাগে না**, এবং TrackFlow-তে এর কোনো ঘরও নেই।

**ধাপ ক: Google Cloud**

1. [Google Cloud Console](https://console.cloud.google.com)-এ project বানান।
2. **APIs & Services** → **Library** → **Data Manager API** → **Enable**।
3. **OAuth consent screen** পূরণ করে app **publish** করুন। "Testing" অবস্থায় থাকলে refresh token 7 দিনে শেষ হয়ে যায়।
4. **Credentials** → **Create credentials** → **OAuth client ID** → **Web application**। **Authorized redirect URIs**-এ `https://developers.google.com/oauthplayground` যোগ করুন।
5. **Client ID** ও **Client secret** টুকে নিন।

**ধাপ খ: Refresh token**

1. [OAuth Playground](https://developers.google.com/oauthplayground) খুলুন।
2. Settings icon → **Use your own OAuth credentials** টিক দিয়ে client ID ও secret দিন।
3. Scope হিসেবে `https://www.googleapis.com/auth/datamanager` লিখে **Authorize APIs** চাপুন। যে Google অ্যাকাউন্টের Ads access আছে, সেটি দিয়ে অনুমতি দিন।
4. **Exchange authorization code for tokens** চেপে **Refresh token** copy করুন।

**ধাপ গ: Google Ads**

1. **Website (Import from clicks)** ধরনের একটি conversion action বানান।
2. সেটি খুললে browser-এর ঠিকানায় `ctId=` এর পরের সংখ্যাটিই **Conversion action ID**। `AW-` দিয়ে শুরু tag ID এটি নয়।
3. Email বা phone পাঠালে customer data terms গ্রহণ করতে হয়।

**ধাপ ঘ: TrackFlow**

| কোথায় | ঘর | কী দেবেন |
|---|---|---|
| Integration | **OAuth client ID** | ধাপ ক থেকে |
| Integration | **OAuth client secret** | ধাপ ক থেকে |
| Integration | **Refresh token** | ধাপ খ থেকে |
| Integration | **Google Ads customer ID** | 10 অঙ্কের অ্যাকাউন্ট নম্বর |
| Integration | **Login customer ID** (ঐচ্ছিক) | Manager (MCC) অ্যাকাউন্ট দিয়ে access থাকলে তার নম্বর |
| Integration | **Quota project ID** (ঐচ্ছিক) | Google চাইলে তবেই |
| Pixel | **Conversion action ID** | ধাপ গ থেকে |

**ধাপ ঙ: Mapping (বাধ্যতামূলক)।** Mapping না থাকলে Google-এ কিছুই যায় না।

1. **Event mapping** → **Add mapping**।
2. **Platform** → **Google Ads (Data Manager API)**।
3. **Applies to** → আপনার conversion action।
4. **When the website sends** → `Purchase`। **Send it as** → `conversion` (শুধু label)।
5. **Add mapping**।

**পরীক্ষা:** **Test events**-এ Google pixel বাছলে **Google click ID** ঘর আসে। এটি বা email, অন্তত একটি দিন। Google event-টি শুধু যাচাই করে (`validateOnly`), গণনা করে না।

**ফলাফল পরে আসে:** Google আগে request গ্রহণ করে, পরে প্রক্রিয়া করে। Event-এর বিস্তারিত পেজে `confirmation: pending` দেখা যায়। প্রতি 15 মিনিটে `trackflow:confirm` চূড়ান্ত ফল আনে। প্রত্যাখ্যাত হলে তা **Failed events**-এ যায়।

| ত্রুটি | কারণ ও সমাধান |
|---|---|
| `oauth_invalid_grant` | Refresh token বাতিল বা মেয়াদ শেষ; app publish করে নতুন token নিন |
| `oauth_invalid_client` | Client ID বা secret ভুল |
| `Google needs a click ID ... or an email or phone number.` | Event-এ `gclid`/`gbraid`/`wbraid`, email বা phone কিছুই নেই |
| `No mapping for Purchase on Google Ads...` | ধাপ ঙ করা হয়নি |
| `PERMISSION_DENIED` | অ্যাকাউন্টের Ads access বা Login customer ID দেখুন |

Official: <https://developers.google.com/data-manager/api>। তুলনার জন্য পুরোনো API: <https://developers.google.com/google-ads/api/docs/conversions/overview>

<a id="s-7-4"></a>

### 7.4 TikTok Events API

**অবস্থা:** সম্পূর্ণ তৈরি ও mock-এ পরীক্ষিত। **অতিরিক্ত সতর্কতা প্রয়োজন।**

> [!WARNING]
> TikTok-এর official নথি তৈরির সময় পড়া যায়নি, তাই payload-এর গঠন তৃতীয় পক্ষের নথি অনুযায়ী বানানো। Test event TikTok Events Manager-এ ঠিকভাবে দেখা না যাওয়া পর্যন্ত **Production** mode চালু করবেন না।

1. **TikTok Events Manager** → আপনার web pixel → **Settings** → **Events API** → **Generate access token**।
2. TrackFlow: **Add integration** → **TikTok Events API** → **Access token**।
3. **Add pixel**: **Pixel code** (pixel-এর নামের নিচের অক্ষর-সংখ্যার code), **Mode** → **Test**, **Test event code** (Events Manager → Test events)।
4. **Test events** থেকে পাঠিয়ে TikTok-এ মিলিয়ে দেখুন: event-এর নাম, value, currency।

**নাম বদল:** `PageView` → `Pageview`, `Lead` → `SubmitForm`। বাকি নাম একই থাকে।

**Test connection** চাপলে একটি আসল test event যায়, কারণ TikTok-এ শুধু যাচাইয়ের ব্যবস্থা নেই। এজন্য pixel-এ test event code থাকতে হয়।

| ত্রুটি | কারণ ও সমাধান |
|---|---|
| HTTP 200, তবু Failed | স্বাভাবিক। TikTok ত্রুটি body-র `code`-এ জানায়; **Platform response** খুলে `message` পড়ুন |
| `This pixel receives website events only.` | `action_source` `website` নয় |
| `TikTok web events need a page URL.` | `event_source_url` দিন |

Official: <https://business-api.tiktok.com/portal/docs>

<a id="s-7-5"></a>

### 7.5 Snapchat Conversions API

**অবস্থা:** সম্পূর্ণ তৈরি ও mock-এ পরীক্ষিত। Live যাচাই বাকি।

1. **Snapchat Ads Manager** → **Business Details** → **Conversions API Tokens** → token বানান। Organisation admin হতে হয়।
2. **Events Manager** থেকে **Snap Pixel ID** নিন।
3. TrackFlow: **Add integration** → **Snapchat Conversions API** → **Conversions API token**।
4. **Add pixel** → **Snap Pixel ID**, website, mode ও প্রয়োজনে test event code।
5. **Test connection** চাপুন। এটি Snapchat-এর validate ঠিকানা ব্যবহার করে, কিছু রেকর্ড হয় না।

**নাম বদল:**

| TrackFlow | Snapchat |
|---|---|
| `PageView` | `PAGE_VIEW` |
| `ViewContent` | `VIEW_CONTENT` |
| `Search` | `SEARCH` |
| `AddToCart` | `ADD_CART` |
| `InitiateCheckout` | `START_CHECKOUT` |
| `AddPaymentInfo` | `ADD_BILLING` |
| `Purchase` | `PURCHASE` |
| `Lead`, `CompleteRegistration` | `SIGN_UP` |
| `Subscribe` | `SUBSCRIBE` |
| `Contact`, `SubmitApplication` ও custom নাম | **Mapping লাগবে**, যেমন `CUSTOM_EVENT_1` |

| ত্রুটি | কারণ ও সমাধান |
|---|---|
| `... is not a Snapchat event name.` | Mapping-এ Snapchat-এর নাম দিন |
| `Snapchat purchases require value and currency.` | দুটিই পাঠান |
| `Snapchat requires an email, a phone, or both IP address and user agent.` | অন্তত একটি পরিচয় দিন |

Snapchat ত্রুটির গঠন প্রকাশ করেনি। TrackFlow `VALID` (বা সমমানের সফল উত্তর) ছাড়া সবকিছু ব্যর্থ ধরে।

Official: <https://developers.snap.com/api/marketing-api/Conversions-API>

<a id="s-7-6"></a>

### 7.6 Custom Webhook

নিজের CRM বা অন্য system-এ event পাঠাতে।

| ঘর | কোথায় | অর্থ |
|---|---|---|
| **Signing secret** (ঐচ্ছিক) | Integration | দিলে প্রতিটি request-এ HMAC-SHA256 স্বাক্ষর থাকে। দেওয়ার পরামর্শ রইল |
| **Custom headers** (ঐচ্ছিক) | Integration | প্রতি লাইনে একটি `Name: value`, যেমন `Authorization: Bearer ...` |
| **Endpoint URL** | Pixel | Public `https` ঠিকানা |

Method, timeout ও payload-এর গঠন pixel-এর form-এ বদলানো যায় ([23.13](#s-23-13))। কিছু না বদলালে `POST`, 15 সেকেন্ড ও নিচের গঠন চলে। Event-এর নাম ও `custom_data`-র parameter mapping দিয়েও বদলানো যায়।

```json
{
  "type": "trackflow.event",
  "test": false,
  "event": {
    "id": "01J...",
    "event_id": "ORDER-1001",
    "event_name": "Purchase",
    "event_time": 1798000000,
    "event_source_url": "https://shop.example.com/thank-you",
    "action_source": "website",
    "source": "server",
    "user_data": { "em": "<sha256>" },
    "custom_data": { "value": 1499, "currency": "BDT" },
    "context": {},
    "consent": null
  }
}
```

**Signature যাচাই (PHP):**

```php
$timestamp = $_SERVER['HTTP_X_TRACKFLOW_TIMESTAMP'];
$expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$rawBody, $secret);
$valid = hash_equals($expected, $_SERVER['HTTP_X_TRACKFLOW_SIGNATURE'])
    && abs(time() - (int) $timestamp) < 300;
```

**নিরাপত্তা:** `http`, private IP (`192.168.x.x`, `127.0.0.1`), redirect এবং 80, 443, 8443 ছাড়া অন্য port প্রত্যাখ্যাত হয়। এতে কেউ webhook দিয়ে আপনার ভেতরের network-এ ঢুকতে পারে না।

| ত্রুটি | সমাধান |
|---|---|
| `The endpoint resolves to a private or reserved address.` | Public ঠিকানা ব্যবহার করুন |
| `The endpoint must use https.` | HTTPS চালু করুন |
| `The endpoint answered HTTP 500.` | আপনার endpoint-এর log দেখুন। TrackFlow আবার চেষ্টা করবে |

Endpoint-কে 15 সেকেন্ডের মধ্যে 2xx উত্তর দিতে হবে। একই event দুবার আসতে পারে, তাই `event.id` দিয়ে পুনরাবৃত্তি এড়ান।

<a id="s-7-7"></a>

### 7.7 Connection test-এ কী হয়

| প্ল্যাটফর্ম | কী পরীক্ষা হয় | কিছু রেকর্ড হয়? |
|---|---|---|
| Meta | Token দিয়ে pixel পড়া যায় কি না | না |
| Google Ads | নমুনা conversion যাচাই | না |
| TikTok | একটি test event | হ্যাঁ, Test events-এ |
| Snapchat | নমুনা event যাচাই | না |
| Webhook | `trackflow.ping` পাঠানো | আপনার endpoint-এর ওপর নির্ভর করে |

Pixel ছাড়া পরীক্ষা করলে সাধারণত **Not confirmed** আসে। আগে pixel যোগ করুন।

<a id="s-7-8"></a>

### 7.8 Test events পেজ

1. **Website**, **Pixel**, **Event** বাছুন।
2. `Purchase` হলে **Value** দিন। **Email** ঐচ্ছিক; নকল email ব্যবহার করুন।
3. **Preview payload** চাপলে কিছু না পাঠিয়ে payload দেখা যায়।
4. **Send test event** চাপুন। ডান পাশে প্ল্যাটফর্মের আসল উত্তর আসবে।

Meta, TikTok ও Snapchat-এ test event code না থাকলে **Send test event** নিষ্ক্রিয় থাকে। Test event analytics-এ গণনা হয় না এবং ব্যর্থ হলে নিজে থেকে আবার চেষ্টা হয় না। এই পেজের তালিকায় শুধু 12টি standard event আছে।

![Test events পেজ (নমুনা তথ্য)](docs/images/test-events.png)

---

<a id="ch-8"></a>

## অধ্যায় 8 — Event Manager ও Event-এর ধারণা

<a id="s-8-1"></a>

### 8.1 Event-এর ধরন

| ধরন | অর্থ | উদাহরণ |
|---|---|---|
| **Browser event** | SDK পাঠায় | কেউ পেজ খুলল |
| **Server event** | আপনার server API-তে পাঠায় | Payment নিশ্চিত হলো |
| **Standard event** | TrackFlow-এর 12টি নির্ধারিত নাম | `Purchase` |
| **Custom event** | নিজের দেওয়া নাম | `brochure_download` |

<a id="s-8-2"></a>

### 8.2 12টি standard event

| Event | কখন ব্যবহার করবেন | Conversion হিসেবে গণনা? |
|---|---|---|
| `PageView` | পেজ খোলা | না |
| `ViewContent` | পণ্য বা সেবার পেজ দেখা | না |
| `Search` | Website-এ কিছু খোঁজা | না |
| `AddToCart` | Cart-এ যোগ | না |
| `InitiateCheckout` | Checkout শুরু | না |
| `AddPaymentInfo` | Payment-এর ধাপ সম্পন্ন (card নম্বর **পাঠাবেন না**) | না |
| `Purchase` | কেনা সম্পন্ন; `value` বাধ্যতামূলক | হ্যাঁ |
| `Lead` | আগ্রহী ব্যক্তির ফর্ম জমা | হ্যাঁ |
| `CompleteRegistration` | Registration সম্পন্ন | হ্যাঁ |
| `Contact` | ফোন, WhatsApp বা email-এ যোগাযোগ | হ্যাঁ |
| `Subscribe` | Subscription শুরু | হ্যাঁ |
| `SubmitApplication` | আবেদন জমা | হ্যাঁ |

"Conversion" মানে analytics-এর **Unique conversions** সংখ্যায় ধরা হয়। বানান ও বড়-ছোট হাতের অক্ষর হুবহু মিলতে হয়: `purchase` লিখলে তা custom event এবং conversion হিসেবে গণনা হয় না।

<a id="s-8-3"></a>

### 8.3 Event-এর অংশ

| অংশ | অর্থ | নিয়ম |
|---|---|---|
| `event_name` | নাম | সর্বোচ্চ 50 অক্ষর; অক্ষর বা সংখ্যা দিয়ে শুরু |
| `event_id` | অনন্য পরিচয় | সর্বোচ্চ 128 অক্ষর, ফাঁকা জায়গা ছাড়া |
| `event_time` | কখন ঘটেছে (Unix সেকেন্ড) | না দিলে এখনকার সময়; সর্বোচ্চ 7 দিন পুরোনো |
| `event_source_url` | কোন পেজে | Browser event-এ বাধ্যতামূলক |
| `action_source` | কোথায় ঘটেছে | Default `website` |
| `user_data` | পরিচয়ের তথ্য | Encrypted হয়ে থাকে; অপরিচিত key বাদ যায় |
| `custom_data` | Value, currency, পণ্য ইত্যাদি | **Pixel-এ পাঠানো হয়**, তাই সংবেদনশীল কিছু দেবেন না |
| `consent` | সম্মতি | `marketing: false` হলে event বাদ |

<a id="s-8-4"></a>

### 8.4 Event-এর জীবনচক্র ও status

| Status (dashboard-এ) | API-তে | অর্থ |
|---|---|---|
| **Stored** | `stored` | Database-এ আছে, queue-তে যায়নি |
| **Queued** | `queued` | Worker-এর অপেক্ষায় |
| **Processing** | `processing` | কাজ চলছে, বা Retry-এর অপেক্ষায় |
| **Delivered** | `delivered` | যেখানে যেখানে পাঠানোর কথা, সব জায়গায় গেছে |
| **Partly delivered** | `partial` | কোথাও গেছে, কোথাও ব্যর্থ |
| **Failed** | `failed` | সব ব্যর্থ |
| **No destination** | `processed` | কোনো pixel-এ পাঠানোর প্রয়োজন হয়নি; কারণ log-এ লেখা থাকে |

<a id="s-8-5"></a>

### 8.5 উদাহরণ

```js
// PageView: নিজে থেকেই যায়

TrackFlow.track('ViewContent', { content_name: 'Blue Shirt', content_ids: ['SKU-1'], value: 500, currency: 'BDT' });

TrackFlow.track('AddToCart', { content_ids: ['SKU-1'], value: 500, currency: 'BDT' });

TrackFlow.track('Lead', { content_name: 'Quote request' });

TrackFlow.track('Purchase', { value: 1499, currency: 'BDT', order_id: 'ORDER-1001' }, { event_id: 'ORDER-1001' });

TrackFlow.track('brochure_download', { content_name: 'Price list 2026' });   // Custom
```

<a id="s-8-6"></a>

### 8.6 একটি event সংগ্রহ বন্ধ করা

1. **Event manager** খুলুন।
2. প্রয়োজনে website বাছুন ও **Filter events**-এ নাম লিখুন।
3. সেই সারির **Collect** switch বন্ধ করুন।

এরপর নতুন event `ignored` (কারণ `event_disabled`) হয়। আগের তথ্য মোছে না। বন্ধ event তালিকায় থেকে যায়, তাই আবার চালু করা যায়।

---

<a id="ch-9"></a>

## অধ্যায় 9 — Event Mapping

<a id="s-9-1"></a>

### 9.1 Mapping কী ও কেন

আপনার website বলে `lead_form_submit`, কিন্তু Meta চেনে `Lead`। **Mapping** এই অনুবাদের কাজ করে। Mapping দিয়ে আরও করা যায়:

- শর্ত মিললে তবেই পাঠানো (যেমন value 1000-এর বেশি)
- অতিরিক্ত parameter যোগ বা বদল
- কোনো event একটি প্ল্যাটফর্মে যাওয়া আটকানো

<a id="s-9-2"></a>

### 9.2 Mapping না থাকলে কী হয়

**Event mapping** পেজের নিচের **Defaults** table-এ এটি দেখা যায়।

| প্ল্যাটফর্ম | Standard নাম | Custom নাম |
|---|---|---|
| Meta | একই নামে যায় | একই নামে যায় (Meta-র custom event) |
| TikTok | প্রয়োজনমতো বদলে যায় | একই নামে যায় |
| Snapchat | `Contact`, `SubmitApplication` ছাড়া বাকিগুলো যায় | **যায় না**, mapping লাগে |
| Google Ads | **যায় না**, সবসময় mapping লাগে | **যায় না** |
| Webhook | একই নামে যায় | একই নামে যায় |

তাই website যদি আগে থেকেই `Purchase` পাঠায়, Meta-র জন্য আলাদা mapping লাগে না।

<a id="s-9-3"></a>

### 9.3 Mapping তৈরি, ধাপে ধাপে

1. **Event mapping** → **Add mapping**।
2. ঘরগুলো পূরণ করুন।
3. **Try it on a sample** খুলে **Preview** চাপুন।
4. ঠিক থাকলে **Add mapping**।

| ঘর | অর্থ |
|---|---|
| **Website** | কোন website-এর event |
| **Platform** | কোন প্ল্যাটফর্ম |
| **Applies to** | **Every ... pixel of this website** বা নির্দিষ্ট একটি pixel |
| **When the website sends** | Website যে নাম পাঠায় (হুবহু; বড়-ছোট হাতের অক্ষর আলাদা) |
| **Send it as** | প্ল্যাটফর্মে যে নামে যাবে। Google-এ `conversion` |
| **Conditions** | শর্ত; **সবগুলো** মিলতে হবে; সর্বোচ্চ 10টি |
| **Parameters** | যোগ বা বদলানোর মান; সর্বোচ্চ 20টি |
| **Priority** | 1–1000; ছোট সংখ্যা আগে যাচাই হয় |
| **Send to this platform** | বন্ধ করলে event এই প্ল্যাটফর্মে **যাবে না** |

![Add mapping](docs/images/mapping.png)

<a id="s-9-4"></a>

### 9.4 শর্ত (Conditions)

| Operator | অর্থ |
|---|---|
| **is** / **is not** | সমান / সমান নয় |
| **contains** / **does not contain** | লেখা আছে / নেই |
| **starts with** | এই লেখা দিয়ে শুরু |
| **is greater than** / **is less than** | সংখ্যা বড় / ছোট |
| **is present** | মানটি আছে |

লেখার তুলনায় বড়-ছোট হাতের অক্ষরের পার্থক্য ধরা হয় না।

যেসব field ব্যবহার করা যায়: `custom_data.` দিয়ে শুরু যেকোনো মান (যেমন `custom_data.value`), `context.` দিয়ে শুরু মান (যেমন `context.utm.source`), `event_source_url`, `event_name`, `event_id`, `source` (`browser` বা `server`), `action_source`।

`user_data` (email, phone) শর্ত বা parameter-এ ব্যবহার করা **যায় না**। এটি ইচ্ছাকৃত নিরাপত্তা।

<a id="s-9-5"></a>

### 9.5 Parameter, Value ও Currency mapping

প্রতিটি parameter-এ তিনটি অংশ: নাম, উৎস (**from field** বা **fixed value**) ও মান।

| উদ্দেশ্য | নাম | উৎস | মান |
|---|---|---|---|
| Website `total` পাঠায়, প্ল্যাটফর্ম `value` চায় | `value` | from field | `custom_data.total` |
| সবসময় BDT | `currency` | fixed value | `BDT` |
| নির্দিষ্ট মান | `value` | fixed value | `500` |
| নিজের parameter | `lead_type` | fixed value | `quote` |

নাম ইংরেজি অক্ষর দিয়ে শুরু হবে এবং শুধু অক্ষর, সংখ্যা ও `_` থাকবে। Value থাকলে কিন্তু currency না থাকলে website-এর **Default currency** বসে।

> [!NOTE]
> Mapping value-কে মুদ্রা থেকে মুদ্রায় রূপান্তর (যেমন BDT → USD) করে না, এবং যোগ-গুণের মতো হিসাবও করতে পারে না।

<a id="s-9-6"></a>

### 9.6 বাস্তব উদাহরণ

**উদাহরণ 1: `purchase` → Meta `Purchase`**

| ঘর | মান |
|---|---|
| Platform | Meta Conversions API |
| When the website sends | `purchase` |
| Send it as | `Purchase` |
| Parameter (যদি website `total` পাঠায়) | `value` ← from field ← `custom_data.total` |

ফল: website `{"total": 1200}` পাঠালে Meta পাবে `Purchase`, `value: 1200`, `currency: BDT`।

সম্ভব হলে website-এই সরাসরি `Purchase` নাম ব্যবহার করুন। তাহলে mapping লাগে না এবং analytics-এ conversion হিসেবেও গণনা হয়।

**উদাহরণ 2: `lead_form_submit` → Meta `Lead`**

When the website sends: `lead_form_submit`; Send it as: `Lead`। শর্ত ও parameter লাগে না।

**উদাহরণ 3: `product_view` → Meta `ViewContent`**

When the website sends: `product_view`; Send it as: `ViewContent`; Parameter: `content_type` ← fixed value ← `product`।

**উদাহরণ 4: শুধু 1000 টাকার বেশি বিক্রি Google Ads-এ**

Platform: Google Ads; Applies to: আপনার conversion action; Event: `Purchase`; Condition: `custom_data.value` **is greater than** `1000`।

**উদাহরণ 5: একটি event একাধিক প্ল্যাটফর্মে**

প্রতিটি প্ল্যাটফর্মের জন্য আলাদা mapping বানান: `lead_form_submit` → Meta `Lead`, → TikTok `SubmitForm`, → Snapchat `SIGN_UP`।

**উদাহরণ 6: নির্দিষ্ট URL-এর PageView Meta-তে যাওয়া আটকানো**

দুটি mapping লাগবে:

| | Mapping ক | Mapping খ |
|---|---|---|
| Event | `PageView` | `PageView` |
| Condition | `event_source_url` contains `/private/` | নেই |
| Priority | 10 | 100 |
| Send to this platform | **বন্ধ** | চালু, Send it as `PageView` |

> [!WARNING]
> কোনো event-এর জন্য একটি mapping বানালেই ওই প্ল্যাটফর্মের default আর কাজ করে না। কোনো mapping-এর শর্ত না মিললে event **পাঠানো হয় না**। তাই শর্তযুক্ত mapping-এর সঙ্গে প্রয়োজনে শর্তহীন আরেকটি mapping (বড় priority সংখ্যা) রাখুন।

<a id="s-9-7"></a>

### 9.7 কোন mapping কার্যকর হয়

1. নির্দিষ্ট pixel-এর mapping থাকলে শুধু সেগুলো দেখা হয়; সব pixel-এর সাধারণ mapping তখন উপেক্ষিত।
2. ছোট **Priority** থেকে বড় ক্রমে দেখা হয়।
3. প্রথম যেটির সব শর্ত মেলে, সেটিই ব্যবহৃত হয়।

<a id="s-9-8"></a>

### 9.8 Preview দিয়ে পরীক্ষা

**Sample event data (JSON)** ঘরে `custom_data`-র নমুনা দিন এবং **Preview** চাপুন। কিছুই পাঠানো হয় না। **Sent as ...** বা **Not sent** কারণসহ দেখা যায়। Preview-তে `event_source_url` হিসেবে website-এর মূল ঠিকানা এবং `source` হিসেবে `browser` ধরা হয়, তাই URL-এর শর্ত এখানে পুরোপুরি পরীক্ষা করা যায় না।

<a id="s-9-9"></a>

### 9.9 Mapping কাজ না করলে

| Log-এ লেখা | অর্থ ও সমাধান |
|---|---|
| `Mapping conditions were not met.` | কোনো শর্ত মেলেনি; event-এর **Custom data** দেখে মিলিয়ে নিন |
| `... is disabled for this platform.` | **Send to this platform** বন্ধ |
| `No mapping for ... on ...` | Google বা Snapchat-এর জন্য mapping বানান |
| Mapping আছে, তবু পুরোনো নামে যাচ্ছে | নামের বানান বা বড়-ছোট হাতের অক্ষর মেলেনি, অথবা অন্য website বাছা হয়েছে |

কারণ দেখতে: **Event logs** → event-এর নামে চাপুন → নিচে **Log**।

---

<a id="ch-10"></a>

## অধ্যায় 10 — No-Code Tracking Rules

<a id="s-10-1"></a>

### 10.1 Rule কী

Website-এর code না বদলে dashboard থেকে "কেউ এই button-এ চাপলে `Contact` পাঠাও" বলা যায়। শর্ত একটাই: website-এ snippet বসানো থাকতে হবে।

<a id="s-10-2"></a>

### 10.2 Rule তৈরি

1. **Tracking rules** → **Add rule**।
2. ঘরগুলো পূরণ করুন। নিচে একটি বাক্যে rule-এর সারাংশ দেখা যাবে; পড়ে মিলিয়ে নিন।
3. **Add rule** চাপুন। এক মিনিটের মধ্যে কার্যকর হয়।

| ঘর | অর্থ |
|---|---|
| **Rule name** | নিজের চেনার জন্য |
| **Website** | কোন website-এ চলবে |
| **When** | কখন চলবে (10.3) |
| **CSS selector** | পেজের কোন অংশ (10.4)। Click ও scroll-এর জন্য বাধ্যতামূলক |
| **On** | কোন পেজে: **Any page**, **URL is**, **URL contains**, **URL starts with**, **URL ends with** |
| **URL or path** | যেমন `/thank-you` |
| **Send event** | Event-এর নাম |
| **Value** | টাকার পরিমাণ; `Purchase`-এ বাধ্যতামূলক |
| **Currency** | খালি রাখলে website-এর default |
| **Parameters** | অতিরিক্ত তথ্য (10.5) |
| **At most once per page** | একই পেজে একবারের বেশি নয় |
| **Rule is on** | চালু বা বন্ধ |

![Add rule](docs/images/rule.png)

Destination বাছাই, priority, একাধিক URL শর্ত ও নিজের website-এ preview: [23.12](#s-23-12)। কিছু না বদলালে event সব যুক্ত pixel-এ যায় এবং একাধিক rule মিললে সবগুলোই চলে।

<a id="s-10-3"></a>

### 10.3 কখন চলবে (When)

| Option | উদাহরণ |
|---|---|
| **Page is opened** | ধন্যবাদ-পেজ খুললে `Lead`। Selector দিলে সেই অংশ পেজে থাকতে হবে |
| **Element is clicked** | ফোন নম্বরে ক্লিক |
| **Form is submitted** | যোগাযোগ ফর্ম জমা |
| **Element scrolls into view** | মূল্যতালিকা পর্দায় এলে (অন্তত অর্ধেক দেখা গেলে) |

<a id="s-10-4"></a>

### 10.4 CSS selector, সহজ ভাষায়

Selector হলো পেজের একটি অংশের ঠিকানা।

| HTML | Selector | মনে রাখুন |
|---|---|---|
| `<button id="signup">` | `#signup` | `id`-র আগে `#` |
| `<a class="buy-button">` | `.buy-button` | `class`-এর আগে `.` |
| `<a href="tel:01712...">` | `a[href^="tel:"]` | "tel:" দিয়ে শুরু link |
| `<a href="https://wa.me/...">` | `a[href*="wa.me"]` | লেখার ভেতরে "wa.me" আছে |
| `<form id="contact-form">` | `#contact-form` | Form-এর id |
| `<div class="card"><button>` | `.card button` | card-এর ভেতরের button |

**Selector খোঁজা:** website-এ অংশটির ওপর right-click → **Inspect**। HTML-এ `id` বা `class` দেখুন। যাচাই করতে **Console** tab-এ লিখুন:

```js
document.querySelector('.buy-button')
```

অংশটি দেখালে ঠিক আছে; `null` এলে ভুল।

<a id="s-10-5"></a>

### 10.5 Rule-এর Parameters

| উৎস | কী পড়ে | উদাহরণ |
|---|---|---|
| **fixed value** | আপনার লেখা মান | `gold` |
| **attribute** | মিলে যাওয়া অংশের HTML attribute | `data-price`; অন্য অংশ থেকে নিতে `#product@data-price` |
| **text of** | অন্য অংশের দৃশ্যমান লেখা | `.product-title` |
| **URL parameter** | URL-এর `?plan=gold` অংশ | `plan` |

Form-এর ঘরে visitor যা লেখেন, rule তা **কখনো পড়ে না**। `value` হিসেবে `৳ 1,299.50`-এর মতো লেখা পড়লে সংখ্যাটি আলাদা করে নেওয়া হয় (ইংরেজি অঙ্ক হতে হবে)।

> [!WARNING]
> **URL parameter** ও **text of** দিয়ে পেজের যেকোনো দৃশ্যমান তথ্য event-এ চলে আসতে পারে। রোগীর নাম, রোগের নাম বা ফোন নম্বর আছে এমন অংশ বাছবেন না।

<a id="s-10-6"></a>

### 10.6 ব্যবহারিক উদাহরণ

**1. ফোন link-এ ক্লিক → `Contact`**

When: **Element is clicked**; Selector: `a[href^="tel:"]`; On: **Any page**; Send event: `Contact`।

**2. ধন্যবাদ-পেজ → `Lead`**

When: **Page is opened**; Selector: খালি; On: **URL contains** `/thank-you`; Send event: `Lead`; **At most once per page** চালু।

**3. Form জমা → `Lead`**

When: **Form is submitted**; Selector: `#contact-form`; Send event: `Lead`।

এটি জমা দেওয়ার **চেষ্টাও** গণনা করে, এমনকি server ফর্ম প্রত্যাখ্যান করলেও। নিশ্চিত ফল চাইলে 2 নম্বর উদাহরণ ভালো। দুটি একসঙ্গে চালালে দুবার গণনা হবে।

**4. দামসহ Add to cart**

HTML: `<button class="add-cart" data-price="500">`। When: **Element is clicked**; Selector: `.add-cart`; Send event: `AddToCart`; Parameter: `value` ← **attribute** ← `data-price`।

**5. মূল্যতালিকা দেখা → `ViewContent`**

When: **Element scrolls into view**; Selector: `#pricing`; Send event: `ViewContent`; **At most once per page** চালু।

<a id="s-10-7"></a>

### 10.7 Rule পরীক্ষা

1. Rule সংরক্ষণের পর এক মিনিট অপেক্ষা করে website reload করুন।
2. Browser Console-এ `TrackFlow.setConfig({ debug: true })` লিখুন।
3. কাজটি করুন (যেমন ক্লিক)। Console-এ `[TrackFlow] queued Contact` আসা উচিত।
4. **Event logs**-এ event-টি দেখুন।

<a id="s-10-8"></a>

### 10.8 সম্পাদনা, বন্ধ ও মোছা

**Edit** খুলে বদলান বা **Rule is on** বন্ধ করুন। **Delete** স্থায়ীভাবে মোছে। তিনটিই এক মিনিটের মধ্যে কার্যকর হয়। এক website-এ সর্বোচ্চ 100টি চালু rule website-এ পাঠানো হয়।

---

<a id="ch-11"></a>

## অধ্যায় 11 — Event Deduplication

<a id="s-11-1"></a>

### 11.1 Duplicate কেন হয়

- একই বিক্রি browser **ও** server দুদিক থেকেই পাঠানো হয়।
- ক্রেতা ধন্যবাদ-পেজ reload করেন।
- Network সমস্যায় একই request আবার যায়।

<a id="s-11-2"></a>

### 11.2 নিয়মটি কী

TrackFlow তিনটি জিনিস মিলিয়ে দেখে: **website + event_name + event_id**। তিনটিই এক হলে দ্বিতীয় copy বাদ যায়।

| প্রথম | দ্বিতীয় | ফল |
|---|---|---|
| `Purchase`, `ORDER-1001` | `Purchase`, `ORDER-1001` | Duplicate, একবার গণনা |
| `Purchase`, `ORDER-1001` | `Purchase`, `ORDER-1002` | দুটি আলাদা বিক্রি |
| `Purchase`, `ORDER-1001` | `Lead`, `ORDER-1001` | দুটি আলাদা event |

**প্রথম copy-ই জেতে।** পরের copy-র বাড়তি তথ্য (যেমন email) যোগ **হয় না**। যতদিন event database-এ থাকে (default 90 দিন), ততদিন duplicate ধরা পড়ে।

<a id="s-11-3"></a>

### 11.3 Purchase-এর সঠিক উদাহরণ

Browser-এ (ধন্যবাদ-পেজ):

```js
TrackFlow.track('Purchase', { value: 1499, currency: 'BDT', order_id: 'ORDER-1001' }, { event_id: 'ORDER-1001' });
```

Server-এ:

```bash
curl -X POST https://track.example.com/api/v1/events \
  -H "Authorization: Bearer YOUR_SECRET_KEY" \
  -H "Content-Type: application/json" \
  -d '{"event_name":"Purchase","event_id":"ORDER-1001","event_source_url":"https://shop.example.com/thank-you","custom_data":{"value":1499,"currency":"BDT","order_id":"ORDER-1001"}}'
```

<a id="s-11-4"></a>

### 11.4 যাচাই

1. ওপরের server command দুবার চালান (test website-এ)।
2. প্রথমবার `"duplicate":false`, দ্বিতীয়বার `"duplicate":true` আসবে।
3. **Event logs**-এ একটিই event থাকবে; বিস্তারিত পেজে **Duplicates: 1 ignored** লেখা থাকবে।

<a id="s-11-5"></a>

### 11.5 পেজে আগে থেকেই Meta Pixel থাকলে

Browser-এর Pixel ও TrackFlow দুটিই Meta-তে পাঠালে Meta event name ও event ID মিলিয়ে প্রায় 48 ঘণ্টার মধ্যে duplicate বাদ দেয়। দুটি উপায়ের একটি বাছুন:

- **উপায় ক:** Website-এর **Tracking** tab-এ **Also fire the Meta Pixel on the page** চালু করুন এবং নিজের `fbq('track', ...)` code **সরান** (`fbq('init', ...)` রাখুন)।
- **উপায় খ:** নিজের `fbq` call-এ একই ID দিন:

```js
var id = TrackFlow.track('Lead', {});
fbq('track', 'Lead', {}, { eventID: id });
```

<a id="s-11-6"></a>

### 11.6 সাধারণ ভুল

| ভুল | ফল |
|---|---|
| Browser ও server-এ আলাদা `event_id` | দুবার গণনা |
| Server-এ `purchase`, browser-এ `Purchase` | আলাদা নামের event হিসেবে বিভ্রান্তি; হুবহু এক নাম দিন |
| সব event-এ একই স্থির ID | প্রথমটি ছাড়া বাকি সব বাদ |
| প্রতি reload-এ নতুন random ID | প্রতি reload-এ নতুন বিক্রি |
| Page views চালু রেখে `pageView()` ডাকা | প্রতি পেজে দুটি `PageView` |

---

<a id="ch-12"></a>

## অধ্যায় 12 — Event Logs ও Failed Events

<a id="s-12-1"></a>

### 12.1 Event logs পড়া

| কলাম | অর্থ |
|---|---|
| **Event** | নাম ও event ID; নামে চাপলে বিস্তারিত খোলে |
| **Source** | **Browser** বা **Server**; পরীক্ষামূলক হলে **Test** চিহ্ন |
| **Status** | [8.4](#s-8-4) দেখুন; ত্রুটি থাকলে নিচে কারণ |
| **Platforms**, **Response** | কোথায় গেছে ও HTTP উত্তর |
| **Duration** | গ্রহণ থেকে শেষ হওয়া পর্যন্ত সময় |
| **Received** | কখন এসেছে |

<a id="s-12-2"></a>

### 12.2 খোঁজা, ছাঁকা ও export

- **খোঁজা:** **Event ID or name starts with** ঘরে শুরুর অংশ লিখুন। মাঝের অংশ দিয়ে খোঁজা যায় না। Email বা phone দিয়েও খোঁজা যায় না, কারণ সেগুলো encrypted।
- **Filter:** website, platform, event, status, source, live/test, তারিখ (**From**, **To**) ও ক্রম। **Clear filters** সব মুছে দেয়।
- **Export CSV:** বর্তমান filter অনুযায়ী সর্বোচ্চ 100,000 event নামে। Email ও phone export হয় না।
- **Apply retention:** মেয়াদ পেরোনো তথ্য এখনই মুছে দেয়। স্থায়ী কাজ; প্রতি রাতে এমনিতেও হয়।

<a id="s-12-3"></a>

### 12.3 একটি event-এর বিস্তারিত

| অংশ | কী দেখবেন |
|---|---|
| ওপরের তথ্য | Status, Event ID, website, পেজ, সময়, duplicate সংখ্যা |
| **Lifecycle** | কোন ধাপে কত সময় লেগেছে |
| **Deliveries** | প্রতিটি pixel-এর ফল, HTTP code, চেষ্টার সংখ্যা, পরের চেষ্টার সময় |
| **Request payload** | কী পাঠানো হয়েছে (ব্যক্তিগত অংশ আড়াল করা) |
| **Platform response** | প্ল্যাটফর্মের উত্তর |
| **User data (masked)**, **Custom data**, **Context**, **Consent** | Event-এর তথ্য |
| **Log** | ধাপে ধাপে কী হয়েছে ও কেন |

![Event-এর বিস্তারিত (নমুনা ব্যর্থতা)](docs/images/event-detail.png)

<a id="s-12-4"></a>

### 12.4 সংবেদনশীল তথ্য আড়াল

| তথ্য | Dashboard-এ যেমন দেখায় |
|---|---|
| Email | `b***@e***` |
| Phone | প্রথম ও শেষ দুই অক্ষর |
| IP | `203.0.***` |
| Hash | প্রথম 6 অক্ষর ও `(sha256)` |
| Token | শুধু শেষ 4 অক্ষর |

<a id="s-12-5"></a>

### 12.5 Delivery-র status ও স্বয়ংক্রিয় Retry

| Status | অর্থ |
|---|---|
| **Pending** / **Processing** | অপেক্ষায় / পাঠানো হচ্ছে |
| **Delivered** | প্ল্যাটফর্ম গ্রহণ করেছে |
| **Retrying** | সাময়িক সমস্যা; আবার চেষ্টা হবে |
| **Failed** | স্থায়ী ত্রুটি, বা সব চেষ্টা শেষ |
| **Skipped** | প্ল্যাটফর্মের শর্ত পূরণ হয়নি বা pixel বন্ধ; কারণ লেখা থাকে |

সাময়িক সমস্যা মানে সংযোগ ব্যর্থ, HTTP 408, 425, 429, 5xx বা প্ল্যাটফর্মের নিজস্ব সাময়িক code। মোট 6 বার চেষ্টা হয়; মাঝের বিরতি প্রায় 30 সেকেন্ড, 2 মিনিট, 10 মিনিট, 30 মিনিট, 2 ঘণ্টা। ভুল token-এর মতো স্থায়ী ত্রুটিতে সঙ্গে সঙ্গে **Failed**।

একই integration-এ অল্প সময়ে 10টি সাময়িক ব্যর্থতা হলে সেটি 2 মিনিট বিরতি নেয়। এই বিরতি চেষ্টার সংখ্যায় ধরা হয় না।

<a id="s-12-6"></a>

### 12.6 Failed events উদ্ধার

1. **Failed events** খুলুন। **Most common causes** থেকে মূল কারণ দেখুন।
2. **আগে কারণ ঠিক করুন** (যেমন নতুন token)। না হলে Retry আবার ব্যর্থ হবে।
3. এক বা একাধিক সারিতে টিক দিন (ওপরের ঘরটি পুরো পেজ বাছে)।
4. **Retry** চাপুন।
5. একটু পর পেজ reload করুন। সফলগুলো **Resolved** তালিকায় `delivered` হিসেবে চলে যায়।

**Dismiss** শুধু তালিকা থেকে সরায়; event পাঠানো হয় না। **Temporary** চিহ্ন মানে ত্রুটিটি সাময়িক ধরনের ছিল।

<a id="s-12-7"></a>

### 12.7 Retry ও Replay-এর পার্থক্য

| | **Retry failed** | **Replay** |
|---|---|---|
| কোথায় যায় | শুধু যেখানে ব্যর্থ | সব সক্রিয় গন্তব্যে, সফলগুলোতেও |
| কখন ব্যবহার | Token ঠিক করার পর | Mapping বদলানোর পর বা নতুন pixel যোগ করলে |
| ঝুঁকি | কম | 48 ঘণ্টার পুরোনো event দুবার গণনা হতে পারে |

পরিচয়ের তথ্য মুছে যাওয়ার (default 30 দিন) পর Retry বা Replay সাধারণত কাজ করে না, কারণ প্ল্যাটফর্ম পরিচয় চায়। Meta ও Snapchat 7 দিনের পুরোনো event নেয় না।

<a id="s-12-8"></a>

### 12.8 সাধারণ ত্রুটি

| ত্রুটি | অর্থ | সমাধান |
|---|---|---|
| `connection_error` | প্ল্যাটফর্মে পৌঁছানো যায়নি | Server-এর internet ও firewall দেখুন; নিজে থেকেই আবার চেষ্টা হবে |
| `100` (Meta) | Pixel-এ access নেই বা তথ্য ভুল | [7.2](#s-7-2) |
| `190` (Meta) | Token বাতিল | নতুন token |
| `no_events_received` | Meta উত্তর দিয়েছে, কিন্তু event নেয়নি | Payload দেখুন |
| `http_429` | বেশি request | অপেক্ষা করুন |
| `internal_error` | TrackFlow-এর ভেতরের ত্রুটি | `storage/logs/laravel.log` দেখুন |
| `rejected_after_processing` | Google পরে প্রত্যাখ্যান করেছে | কারণের code দেখুন |

---

<a id="ch-13"></a>

## অধ্যায় 13 — Analytics Dashboard

<a id="s-13-1"></a>

### 13.1 সংখ্যাগুলোর অর্থ

| সংখ্যা | কীভাবে গণনা হয় |
|---|---|
| **Total events** | গৃহীত event; test ও duplicate বাদে |
| **Unique conversions** | [8.2](#s-8-2)-এর ছয়টি conversion event, প্রতিটি event ID একবার |
| **Successful** | সব গন্তব্যে পৌঁছেছে |
| **Failed** | অন্তত একটি গন্তব্যে ব্যর্থ (**Partly delivered**-ও এতে ধরা হয়) |
| **Browser events** / **Server events** | উৎস অনুযায়ী |
| **Pending** | এখনো শেষ হয়নি |
| **Platform delivery rate** | delivered ÷ (delivered + failed), প্রতিটি প্ল্যাটফর্মের delivery ধরে। Skipped ও pending বাদ |

ছোট লেখায় `+18% vs previous period` মানে একই দৈর্ঘ্যের আগের সময়ের সঙ্গে তুলনা।

**উদাহরণ:** 100টি event Meta ও TikTok দুই জায়গায় গেল। Meta-তে সব সফল, TikTok-এ 10টি ব্যর্থ। তাহলে Total = 100, Successful = 90, Failed = 10, Delivery rate = 190 ÷ 200 = 95%।

> [!WARNING]
> **Platform** filter দিলে সংখ্যাগুলো event নয়, ওই প্ল্যাটফর্মের **delivery** গণনা করে। তখন **Unique conversions** মানে ওই প্ল্যাটফর্মে সফলভাবে পৌঁছানো conversion।

<a id="s-13-2"></a>

### 13.2 Chart

| Chart | প্রশ্ন |
|---|---|
| **Events over time** | প্রতিদিন কত এলো, গেল, ব্যর্থ হলো? |
| **Conversions** | প্রতিদিন কত conversion? |
| **Outcome** | মোট event-এর শেষ ফল কী? |
| **Deliveries by platform** | কোন প্ল্যাটফর্মে কত? |
| **Events by website**, **Event types** | সবচেয়ে বেশি 10টি |
| **Platform performance** (table) | প্ল্যাটফর্ম অনুযায়ী পূর্ণ হিসাব |

![Analytics পেজ (নমুনা তথ্য)](docs/images/analytics.png)

<a id="s-13-3"></a>

### 13.3 Filter

তারিখ (**Today**, **Last 7 days**, **Last 30 days**, **Last 90 days**, **Custom range**), website, platform ও event। Custom range সর্বোচ্চ 366 দিন।

<a id="s-13-4"></a>

### 13.4 হিসাবের নিয়ম

- সব সংখ্যা database-এর আসল event থেকে আসে; কোনো নকল মান নেই।
- দৈনিক যোগফল `analytics_daily` table-এ থাকে। আজ ও গতকালের হিসাব পেজ খুললেই প্রয়োজনমতো হালনাগাদ হয়।
- পুরোনো event মুছে গেলেও দৈনিক যোগফল থাকে।
- দিনের শুরু-শেষ `TRACKFLOW_REPORTING_TIMEZONE` অনুযায়ী। বাংলাদেশের জন্য তথ্য জমা শুরুর **আগেই** `Asia/Dhaka` দিন; পরে বদলালে পুরোনো দিনের হিসাব নতুন করে হয় না।
- Meta বা Google-এর সংখ্যার সঙ্গে হুবহু মিলবে না, কারণ তারা শুধু বিজ্ঞাপনের সঙ্গে সম্পর্কিত event নিজেদের নিয়মে গণনা করে।

বিজ্ঞাপনের খরচ ও ROAS আলাদা পেজে: [23.10](#s-23-10)।

---

<a id="ch-14"></a>

## অধ্যায় 14 — Security Settings

<a id="s-14-1"></a>

### 14.1 মূল কথা

TrackFlow-তে দুই স্তরের তালা: আগে network ও access key (এই অধ্যায়), তারপর login ([23.1](#s-23-1))। Owner account না বানানো পর্যন্ত login লাগে না; তখন যে dashboard খুলতে পারে, সে সবকিছু দেখতে, বদলাতে ও মুছতে পারে। তাই **সবার আগে owner account বানান**।

| Mode | কে খুলতে পারে | কখন |
|---|---|---|
| **LAN only** (default) | একই private network ও এই কম্পিউটার | অফিসের ভেতরের server |
| **IP allowlist** | শুধু তালিকার IP | Internet-এর server; **প্রস্তাবিত** |
| **Public** | যে কেউ | শুধু access key-সহ; নইলে নয় |

**Combined Security:** যেকোনো mode-এর সঙ্গে **Require an access key** চালু করা যায়। তখন অনুমোদিত network **এবং** সঠিক key দুটিই লাগে। Internet-এর server-এ **IP allowlist + login + দুই ধাপের code** সবচেয়ে নিরাপদ।

<a id="s-14-2"></a>

### 14.2 LAN only

**Settings** → **LAN only** → **Save access settings**। অনুমোদিত ঠিকানা: `127.x.x.x`, `10.x.x.x`, `172.16–31.x.x`, `192.168.x.x`, `169.254.x.x` এবং IPv6-এর সমতুল্য।

<a id="s-14-3"></a>

### 14.3 IP allowlist

1. **Settings**-এ **Your address is ...** থেকে নিজের IP দেখুন।
2. **IP allowlist** বাছুন।
3. **Allowed addresses**-এ প্রতি লাইনে একটি IP বা CIDR range লিখুন:

```text
203.0.113.7
198.51.100.0/24
192.168.1.0/24
```

4. **Save access settings** চাপুন।

নিজের ঠিকানা বাদ পড়লে TrackFlow save করতে দেয় না ("This would lock you out")। Internet সংযোগের IP বদলে গেলে (dynamic IP) আবার যোগ করতে হবে।

<a id="s-14-4"></a>

### 14.4 Access key

1. **Settings** → **Create key**। `tfdk_` দিয়ে শুরু key দেখানো হবে, **একবারই**। সংরক্ষণ করুন।
2. **Require an access key** চালু করুন।
3. **Save access settings** চাপুন।

এরপর যে কেউ dashboard খুললে **Enter your access key** পেজ আসবে। মিনিটে 5 বারের বেশি চেষ্টা করা যায় না। **Replace key** চাপলে বাকি সবাই বেরিয়ে যায় এবং নতুন key লাগে।

<a id="s-14-5"></a>

### 14.5 Command দিয়ে access বদলানো

এই command-টি project-এ আছে এবং server-এর terminal থেকে চলে:

```bash
php artisan trackflow:access                                  # বর্তমান অবস্থা দেখায়
php artisan trackflow:access lan                              # LAN only
php artisan trackflow:access allowlist --ip=203.0.113.7       # একটি IP
php artisan trackflow:access allowlist --ip=203.0.113.7 --ip=198.51.100.0/24
php artisan trackflow:access --disable-key                    # Access key বন্ধ
```

`--ip` দিলে পুরোনো তালিকা **বদলে** যায়, যোগ হয় না। তাই সব IP একসঙ্গে দিন।

<a id="s-14-6"></a>

### 14.6 Lockout থেকে উদ্ধার

1. Server-এ SSH বা সরাসরি ঢুকুন এবং project folder-এ যান।
2. কারণ অনুযায়ী চালান:
   - IP বদলে গেছে: `php artisan trackflow:access allowlist --ip=নতুন-IP`
   - Key হারিয়েছে: `php artisan trackflow:access --disable-key`
3. Dashboard খুলে নতুন key বানিয়ে আবার চালু করুন।

বিকল্প: `.env`-এ `TRACKFLOW_DASHBOARD_MODE=lan` দিলে সংরক্ষিত mode-এর ওপর এটি কার্যকর হয়। Config cache করা থাকলে `php artisan optimize` চালান। কাজ শেষে লাইনটি সরান; নইলে Settings-এর পছন্দ কার্যকর হবে না।

<a id="s-14-7"></a>

### 14.7 Cloudflare বা proxy-র পেছনে

Proxy থাকলে সব visitor-এর ঠিকানা proxy-র মতো দেখায়। বিশ্বস্ত proxy না জানালে TrackFlow নিরাপত্তার জন্য dashboard আটকে দেয় (LAN ও allowlist mode-এ)। `.env`-এ proxy-র IP দিন:

```dotenv
TRACKFLOW_TRUSTED_PROXIES=127.0.0.1,198.51.100.10
```

এটি visitor-এর সঠিক IP প্ল্যাটফর্মে পাঠাতেও দরকার। কখনো অচেনা ঠিকানা দেবেন না, এবং server-এ যেন proxy এড়িয়ে সরাসরি ঢোকা না যায় তা firewall দিয়ে নিশ্চিত করুন।

<a id="s-14-8"></a>

### 14.8 Dashboard আটকালে tracking বন্ধ হয় কি?

**না।** Access mode শুধু dashboard-এর পেজে কার্যকর। এগুলো সবসময় খোলা থাকে:

- `/tracker.js`
- `/api/v1/*` (নিজস্ব key ও domain যাচাই আছে)
- `/up`

> [!WARNING]
> Firewall বা nginx দিয়ে **পুরো site** নির্দিষ্ট IP-তে সীমাবদ্ধ করলে visitor-দের event-ও আটকে যাবে। Network স্তরে সীমা দিলে `/tracker.js` ও `/api/` সবার জন্য খোলা রাখুন।

<a id="s-14-9"></a>

### 14.9 Public API-র নিরাপত্তা

| ঠিকানা | সুরক্ষা |
|---|---|
| `/api/v1/collect` | Public ID, domain তালিকা, bot filter, মিনিটে প্রতি IP 120 ও প্রতি site 6000 request, 64 KB সীমা |
| `/api/v1/events` ইত্যাদি | Secret key বা API key; মিনিটে প্রতি key 1200 |

**Settings**-এর **API accepts website secret keys** ও **API accepts API keys** দিয়ে যেকোনো ধরনের key বন্ধ করা যায়।

Browser-এর বাইরে থেকে কেউ domain নকল করতে পারে, তাই গুরুত্বপূর্ণ বিক্রি সবসময় **server থেকে** নিশ্চিত করুন।

<a id="s-14-10"></a>

### 14.10 Credential রক্ষা ও বদলানো (Rotation)

- Token encrypted থাকে; website key-গুলোর শুধু hash থাকে।
- Token কখনো chat, email বা screenshot-এ দেবেন না।

| কী বদলাবেন | কীভাবে |
|---|---|
| Platform token | প্ল্যাটফর্মে নতুন token → **Integrations** → **Edit** → token ঘরে দিন → **Test connection** → পুরোনোটি প্ল্যাটফর্মে বাতিল |
| Website secret | **Keys** → **Regenerate** → server-এ নতুন key বসান |
| API key | নতুন বানান → system-এ বসান → পুরোনোটি **Revoke** |
| Dashboard key | **Settings** → **Replace key** |

---

<a id="ch-15"></a>

## অধ্যায় 15 — Privacy ও Healthcare Data Protection

<a id="s-15-1"></a>

### 15.1 কেন এই অধ্যায় জরুরি

> [!WARNING]
> TrackFlow একটি marketing সরঞ্জাম, রোগীর তথ্য ব্যবস্থাপনার software নয়। যথাযথ আইনি ও privacy পর্যালোচনা ছাড়া রোগীর পরিচয় বা স্বাস্থ্যতথ্য বিজ্ঞাপন প্ল্যাটফর্মে পাঠাবেন না। এই অধ্যায় সাধারণ প্রযুক্তিগত নির্দেশনা, আইনি পরামর্শ নয়।

হাসপাতালের website-এ সাধারণ তথ্যও সংবেদনশীল হতে পারে। কেউ `/departments/cancer` পেজ দেখেছেন এবং তাঁর email জানা আছে, এই দুটি মিলে একজন মানুষের সম্ভাব্য রোগ প্রকাশ করে।

<a id="s-15-2"></a>

### 15.2 Hash করলেই নিরাপদ নয়

Hash করা email দিয়ে প্ল্যাটফর্ম ব্যক্তিকে **চিনতে পারে**; সেটিই hash পাঠানোর উদ্দেশ্য। তাই "email তো hash করা" স্বাস্থ্যতথ্য পাঠানোর যুক্তি হতে পারে না।

<a id="s-15-3"></a>

### 15.3 ঝুঁকির তালিকা

| তথ্য | উদাহরণ | কী করবেন |
|---|---|---|
| রোগীর পরিচয় | নাম, ফোন, email, NID, রোগী নম্বর | বিজ্ঞাপন প্ল্যাটফর্মে পাঠাবেন না; `identify()` ব্যবহার করবেন না |
| চিকিৎসার ইতিহাস | রোগ, report, পরীক্ষার ফল | কখনো event-এ দেবেন না |
| Prescription | ওষুধের নাম, ডোজ | কখনো event-এ দেবেন না |
| Appointment | ডাক্তার, বিভাগ, তারিখ, কারণ | শুধু সাধারণ "যোগাযোগ করেছে" ধরনের event, পর্যালোচনার পর |
| পেজের URL | `/departments/oncology` | সেই পেজে snippet বসাবেন না |
| Query parameter | `?patient_id=123&disease=...` | URL-এ রাখবেন না |
| Button-এর লেখা, form-এর নাম | "Book HIV test" | **Button clicks** ও **Form submissions** বন্ধ রাখুন |

<a id="s-15-4"></a>

### 15.4 TrackFlow কী সরায়, আর কী সরায় না

| নিজে থেকে সরায় বা আড়াল করে | **সরায় না** |
|---|---|
| `password`, `cvv`, `card_number`, `pin`, `otp`, `access_token`, `national_id`, `passport` ধরনের **নামের** key | অন্য নামের field-এ লেখা রোগ, ডাক্তার বা বিভাগের নাম |
| `nid`, `patient`, `disease`, `diagnosis`, `doctor`, `prescription`, `medical_record`, `blood_group` থাকা key, URL parameter-সহ | মানুষের নাম, যদি key-এর নাম সাধারণ হয় |
| বৈধ card নম্বরের মতো সংখ্যা | URL-এর path, যেমন `/departments/oncology` |
| `custom_data`, URL query ও পেজের শিরোনামে থাকা email ও ফোন নম্বর | পেজের শিরোনাম (`title`) ও referrer; এগুলো database-এ থাকে |
| URL-এ `name`, `phone`, `email`, `mobile`, `address`, `token`, `code` ইত্যাদি **নামের** parameter-এর মান | |
| Form-এর ঘরে লেখা তথ্য (SDK কখনো পড়ে না) | |

`custom_data` ও `event_source_url` pixel-এ পাঠানো হয়। Referrer TikTok-এ যায়, আর `context` (শিরোনাম, referrer ইত্যাদি) webhook-এ যায়।

> [!WARNING]
> স্বয়ংক্রিয় ছাঁকনি শেষ রক্ষাকবচ, প্রধান সুরক্ষা নয়। সংবেদনশীল তথ্য শুরুতেই পাঠাবেন না।

<a id="s-15-5"></a>

### 15.5 হাসপাতালের জন্য প্রস্তাবিত নিরাপদ নীতি

> [!NOTE]
> সবচেয়ে সহজ ও নিরাপদ উপায়: **Healthcare privacy mode** চালু করুন ([23.2](#s-23-2))। নিচের অনেক ধাপ তখন নিজে থেকেই কার্যকর হয়।

1. **Snippet শুধু সাধারণ পেজে বসান:** home, about, সাধারণ যোগাযোগ, career। রোগ বা বিভাগভিত্তিক পেজ, appointment ফর্ম, patient portal, report download ও payment পেজে বসাবেন না। একই snippet সব পেজে থাকলে এসব URL **Pages that are never tracked**-এ দিন ([23.3](#s-23-3)); তবু snippet না বসানোই সবচেয়ে নির্ভরযোগ্য।
2. **Tracking tab:**

| Setting | প্রস্তাবিত |
|---|---|
| **Consent** | **Opt-in — send only after the visitor agrees** |
| **Form submissions**, **Button clicks**, **Product views** | বন্ধ |
| **Also fire the Meta Pixel on the page** | বন্ধ |
| **Collect ad click IDs** | আইনি পর্যালোচনার আগে বন্ধ |

3. **`identify()` ব্যবহার করবেন না।** Server API-তেও `email`, `phone`, `first_name`, `date_of_birth` পাঠাবেন না।
4. **শুধু সাধারণ event:** `PageView` ও `Contact`। "CancerAppointment"-এর মতো নাম দেবেন না।
5. **মেয়াদ কমান:** **Settings** tab-এ **Identities, days** 1 থেকে 7, **Events, days** 30 বা প্রয়োজন অনুযায়ী।
6. **দ্বিতীয় স্তর:** সংবেদনশীল URL প্ল্যাটফর্মে যাওয়া আটকাতে [9.6](#s-9-6)-এর উদাহরণ 6-এর mapping ব্যবহার করুন। মনে রাখুন, তখনও event TrackFlow-এর database-এ থাকে।
7. **চালুর আগে:** একটি event-এর **Request payload** খুলে দেখুন আসলে কী যাচ্ছে।
8. **Dashboard:** **IP allowlist**, login ও দুই ধাপের code চালু রাখুন।
9. আইনজীবী বা privacy দায়িত্বপ্রাপ্ত ব্যক্তির লিখিত অনুমোদন নিন এবং প্রতিটি প্ল্যাটফর্মের স্বাস্থ্যতথ্য নীতি পড়ুন।

> [!NOTE]
> Browser event-এ visitor-এর IP ও user agent সবসময় সংগ্রহ হয় এবং Meta, TikTok, Snapchat ও webhook-এ পাঠানো হয়। প্রতিটি pixel-এ পাঠানো বন্ধ করা যায়, তবে তখন Meta, TikTok ও Snapchat event নাও নিতে পারে ([23.2](#s-23-2))। এটি গ্রহণযোগ্য না হলে সেই website-এ বিজ্ঞাপন pixel যুক্ত করবেন না।

<a id="s-15-6"></a>

### 15.6 Consent (সম্মতি)

| Mode | আচরণ |
|---|---|
| **Not managed here** | স্পষ্টভাবে `denied` না হলে পাঠায় |
| **Opt-out** | Visitor না বলা পর্যন্ত পাঠায় |
| **Opt-in** | Visitor রাজি হওয়ার আগে কিছু পাঠায় না, cookie-ও রাখে না |

TrackFlow-এর নিজস্ব banner চালু করা যায় ([23.4](#s-23-4))। নিজের banner থাকলে সেখান থেকে ডাকুন:

```html
<button onclick="TrackFlow.consent('granted')">আমি রাজি</button>
<button onclick="TrackFlow.consent('denied')">না</button>
```

Opt-in mode-এ সম্মতির আগের সর্বোচ্চ 50টি event পেজের memory-তে থাকে এবং রাজি হলে পাঠানো হয়। Server API থেকে পাঠালে opt-in website-এ `"consent": {"marketing": true}` দিতে হবে, নইলে event `consent_required` কারণে বাদ যায়।

<a id="s-15-7"></a>

### 15.7 তথ্য রাখার মেয়াদ

| কী | Default | কোথায় বদলাবেন |
|---|---|---|
| Event | 90 দিন | Website → **Settings** → **Events, days** |
| পরিচয় (email, phone, IP, click ID) | 30 দিন | **Identities, days** |
| প্রক্রিয়ার log | 30 দিন | **Logs, days** |
| Audit log | 365 দিন | `.env`: `TRACKING_AUDIT_RETENTION_DAYS` |

প্রতি রাতে 03:10-এ (`TRACKFLOW_REPORTING_TIMEZONE` অনুযায়ী) মেয়াদ পেরোনো তথ্য মুছে যায়; Scheduler চালু থাকতে হবে। প্ল্যাটফর্মে ইতিমধ্যে পাঠানো তথ্য এতে মোছে না; সেজন্য প্ল্যাটফর্মের নিজস্ব ব্যবস্থা ব্যবহার করতে হবে। নির্দিষ্ট ব্যক্তির সব তথ্য email বা ফোন দিয়ে খুঁজে মোছা যায়: [23.5](#s-23-5)।

---

<a id="ch-16"></a>

## অধ্যায় 16 — Queue ও Scheduler

<a id="s-16-1"></a>

### 16.1 Queue কী, কেন লাগে

রেস্তোরাঁয় order নেওয়া আর রান্না করা আলাদা কাজ। Order (event) সঙ্গে সঙ্গে নেওয়া হয়, রান্না (Meta-তে পাঠানো) পেছনে চলে। এতে website দ্রুত উত্তর পায়, আর Meta ধীর হলেও event হারায় না।

প্রতিটি event-এ দুই ধরনের কাজ হয়:

1. `ProcessTrackingEvent`: কোন কোন pixel-এ যাবে ঠিক করে।
2. `DeliverTrackingEvent`: প্রতি pixel-এর জন্য একটি, আসল পাঠানোর কাজ।

<a id="s-16-2"></a>

### 16.2 Worker চালানো

```bash
php artisan queue:work                                            # Development
php artisan queue:work --tries=3 --timeout=60 --max-time=3600     # Production (Supervisor-এর মাধ্যমে)
```

`--max-time=3600` মানে এক ঘণ্টা পর worker নিজে বন্ধ হয়; Supervisor তাকে আবার চালু করে। এতে memory পরিষ্কার থাকে।

<a id="s-16-3"></a>

### 16.3 Worker restart

Worker পুরোনো code ও setting memory-তে রাখে। তাই **code হালনাগাদ বা `.env` বদলের পর** চালান:

```bash
php artisan queue:restart
```

এটি চলমান কাজ শেষ করিয়ে worker বন্ধ করে। Supervisor থাকলে নিজে থেকে আবার চালু হয়; terminal-এ চালালে আপনাকেই আবার `php artisan queue:work` দিতে হবে।

<a id="s-16-4"></a>

### 16.4 পর্যবেক্ষণ ও Failed job

Dashboard-এর **Queue** পেজই সবচেয়ে সহজ। Terminal থেকে:

```bash
php artisan queue:failed          # ব্যর্থ job-এর তালিকা
php artisan queue:retry all       # সব আবার চালান
php artisan queue:retry UUID      # একটি
php artisan queue:forget UUID     # একটি মুছুন
```

**Failed job** আর **Failed event** এক নয়। Failed job মানে program ভেঙে পড়েছে (যেমন database সংযোগ বিচ্ছিন্ন)। Failed event মানে প্ল্যাটফর্ম event নেয়নি।

<a id="s-16-5"></a>

### 16.5 Scheduler

| Command | কখন | কাজ |
|---|---|---|
| `trackflow:sweep` | প্রতি মিনিট | হারানো event ও বকেয়া retry আবার queue-তে দেয় |
| `trackflow:aggregate` | প্রতি 10 মিনিট | দৈনিক analytics |
| `trackflow:confirm` | প্রতি 15 মিনিট | Google conversion-এর চূড়ান্ত ফল |
| `trackflow:prune` | প্রতিদিন 03:10 UTC | মেয়াদ পেরোনো তথ্য মোছে |
| `queue:prune-failed --hours=720` | প্রতিদিন 03:40 UTC | 30 দিনের পুরোনো failed job মোছে |

```bash
php artisan schedule:list         # তালিকা ও পরের সময়
php artisan trackflow:sweep       # হাতে একবার চালানো
```

সফল হলে `Re-queued 0 event(s) and 0 delivery(ies).`-এর মতো লেখা আসে।

<a id="s-16-6"></a>

### 16.6 কোন queue driver?

| `QUEUE_CONNECTION` | কখন |
|---|---|
| `database` | ছোট-মাঝারি website; বাড়তি কিছু লাগে না (default) |
| `redis` | বেশি traffic |
| `failover` | আগে Redis, ব্যর্থ হলে database। **দুটি** worker লাগে: `php artisan queue:work redis` ও `php artisan queue:work database` |
| `sync` | শুধু পরীক্ষা; production-এ নয় |

Redis বন্ধ হলে `redis` driver নিজে database-এ যায় **না**; সেজন্য `failover` লাগে। তবে event আগেই database-এ জমা থাকে, তাই Redis ফিরলে `trackflow:sweep` সেগুলো উদ্ধার করে।

ভারী traffic-এ দুই ধরনের কাজ আলাদা queue-তে রাখা যায়: `.env`-এ `TRACKING_QUEUE_PROCESS=process` ও `TRACKING_QUEUE_DELIVER=deliver`। তখন worker-কে নাম বলে দিতে হবে: `php artisan queue:work --queue=process,deliver`। না বললে কাজ জমে থাকবে।

---

<a id="ch-17"></a>

## অধ্যায় 17 — Environment Configuration

<a id="s-17-1"></a>

### 17.1 `.env` বদলানোর নিয়ম

1. `.env`-এর একটি নিরাপদ copy রাখুন।
2. মান বদলান। ফাঁকা জায়গা থাকলে উদ্ধৃতিচিহ্ন দিন: `APP_NAME="My Track"`।
3. চালান:

```bash
php artisan config:clear      # Development
php artisan optimize          # Production
php artisan queue:restart     # দুই ক্ষেত্রেই, তারপর worker চালু আছে কি না দেখুন
```

4. TrackFlow-এর বর্তমান মান দেখতে: `php artisan config:show tracking`

> [!WARNING]
> `.env` কখনো git-এ দেবেন না বা কাউকে পাঠাবেন না। প্ল্যাটফর্মের token এখানে **লেখা হয় না**; সেগুলো dashboard-এ দিতে হয়।

<a id="s-17-2"></a>

### 17.2 আবশ্যিক variable

| Variable | উদ্দেশ্য | উদাহরণ | কখন বদলাবেন |
|---|---|---|---|
| `APP_KEY` | Encryption key | `php artisan key:generate` বানায় | প্রায় কখনোই নয়; 17.7 দেখুন |
| `APP_ENV` | পরিবেশ | `production` | Server-এ তোলার সময় |
| `APP_DEBUG` | বিস্তারিত error দেখানো | `false` | Production-এ সবসময় `false` |
| `APP_URL` | Application-এর ঠিকানা | `https://track.example.com` | Domain বদলালে |
| `DB_CONNECTION` | Database-এর ধরন | `mysql` | – |
| `DB_HOST`, `DB_PORT` | Database server | `127.0.0.1`, `3306` | Database আলাদা server-এ থাকলে |
| `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Database-এর নাম ও access | `trackflow`, `trackflow`, – | Installation-এর সময় |
| `QUEUE_CONNECTION` | Queue driver | `database` | [16.6](#s-16-6) |
| `CACHE_STORE` | Cache driver | `database` | Redis নিলে `redis` |
| `SESSION_DRIVER` | Session রাখার জায়গা | `database` | সাধারণত নয় |

<a id="s-17-3"></a>

### 17.3 TrackFlow-এর নিজস্ব variable (সব ঐচ্ছিক)

| Variable | Default | উদ্দেশ্য ও কখন বদলাবেন |
|---|---|---|
| `TRACKFLOW_PUBLIC_URL` | Dashboard-এর ঠিকানা | Snippet-এর ঠিকানা। Production-এ দিন: `https://track.example.com` |
| `TRACKFLOW_REPORTING_TIMEZONE` | `UTC` | Analytics-এর দিন। বাংলাদেশে `Asia/Dhaka`; তথ্য জমার আগেই দিন |
| `TRACKFLOW_DASHBOARD_MODE` | খালি | `public`, `lan` বা `allowlist`; lockout উদ্ধারের জন্য |
| `TRACKFLOW_TRUSTED_PROXIES` | খালি | Proxy-র IP, কমা দিয়ে |
| `TRACKFLOW_HEALTH_TOKEN` | খালি | দিলে `GET /api/v1/health` চালু হয় |
| `TRACKFLOW_BACKLOG_MINUTES` | `15` | Event এত মিনিট অপেক্ষা করলে সমস্যা ধরা হয় |
| `TRACKFLOW_BACKUP_KEY` | খালি | দিলে প্রতি রাতে encrypted backup হয় |
| `TRACKFLOW_BACKUP_PATH` | `storage/app/private/backups` | Backup-এর folder |
| `TRACKFLOW_BACKUP_DAYS` | `14` | Backup কত দিন থাকবে |
| `TRACKFLOW_MYSQLDUMP` | `mysqldump` | অন্য জায়গায় থাকলে পুরো path |
| `TRACKFLOW_INDEX_KEY` | `APP_KEY` থেকে | Email/ফোন খোঁজার key; বদলালে `trackflow:index-identities --all` |
| `TRACKING_BLOCKED_KEYS` | `nid,patient,disease,...` | যেসব field কখনো জমা হয় না |
| `TRACKING_MAX_PAYLOAD_KB` | `64` | এক request-এর সর্বোচ্চ আকার |
| `TRACKING_MAX_BATCH` | `20` | এক request-এ সর্বোচ্চ event |
| `TRACKING_RATE_BROWSER_PER_IP` | `120` | মিনিটে প্রতি visitor IP |
| `TRACKING_RATE_BROWSER_PER_SITE` | `6000` | মিনিটে প্রতি website; বেশি traffic-এ বাড়ান |
| `TRACKING_RATE_SERVER_PER_KEY` | `1200` | মিনিটে প্রতি key |
| `TRACKING_RETENTION_DAYS` | `90` | Event রাখার দিন |
| `TRACKING_PII_RETENTION_DAYS` | `30` | পরিচয় রাখার দিন |
| `TRACKING_LOG_RETENTION_DAYS` | `30` | Log রাখার দিন |
| `TRACKING_AUDIT_RETENTION_DAYS` | `365` | Audit log |
| `TRACKING_QUEUE_PROCESS` | `default` | প্রথম ধাপের queue-র নাম |
| `TRACKING_QUEUE_DELIVER` | `default` | পাঠানোর queue-র নাম |
| `TRACKING_MAX_ATTEMPTS` | `6` | সর্বোচ্চ চেষ্টা |
| `TRACKING_BREAKER_THRESHOLD` | `10` | কতগুলো ব্যর্থতার পর বিরতি |
| `TRACKING_BREAKER_COOLDOWN` | `120` | বিরতির সেকেন্ড |
| `TRACKFLOW_WEBHOOK_ALLOW_HTTP` | `false` | `http` webhook; `false` রাখুন |
| `TRACKFLOW_WEBHOOK_UNSAFE_HOSTS` | খালি | শুধু development; production-এ খালি রাখুন |

Website-এর **Settings** tab-এ আলাদা মেয়াদ দেওয়া থাকলে সেটিই কার্যকর হয়।

<a id="s-17-4"></a>

### 17.4 প্ল্যাটফর্মের ঠিকানা ও version (ঐচ্ছিক)

| Variable | Default |
|---|---|
| `META_GRAPH_VERSION` / `META_GRAPH_URL` | `v25.0` / `https://graph.facebook.com` |
| `GOOGLE_DATA_MANAGER_VERSION` / `GOOGLE_DATA_MANAGER_URL` | `v1` / `https://datamanager.googleapis.com` |
| `GOOGLE_OAUTH_TOKEN_URL` | `https://oauth2.googleapis.com/token` |
| `TIKTOK_API_VERSION` / `TIKTOK_API_URL` | `v1.3` / `https://business-api.tiktok.com` |
| `SNAPCHAT_API_VERSION` / `SNAPCHAT_API_URL` | `v3` / `https://tr.snapchat.com` |

প্ল্যাটফর্ম পুরোনো version বন্ধ করার ঘোষণা দিলে version বদলান, তারপর test event পাঠিয়ে দেখুন। URL শুধু mock server দিয়ে পরীক্ষার সময় বদলাবেন।

<a id="s-17-5"></a>

### 17.5 Redis, session, log ও অন্যান্য (ঐচ্ছিক)

| Variable | `.env.example`-এ | উদ্দেশ্য |
|---|---|---|
| `REDIS_HOST`, `REDIS_PORT`, `REDIS_PASSWORD` | `127.0.0.1`, `6379`, `null` | Redis সংযোগ |
| `REDIS_CLIENT` | `phpredis` | PHP `redis` extension না থাকলে মান যা-ই হোক, `predis` ব্যবহৃত হয় |
| `REDIS_QUEUE`, `REDIS_QUEUE_RETRY_AFTER`, `DB_QUEUE_RETRY_AFTER` | নেই (`default`, `180`, `180`) | `retry_after` worker-এর `--timeout`-এর চেয়ে বড় রাখুন |
| `CACHE_PREFIX` | মন্তব্য করা | একই Redis একাধিক app ব্যবহার করলে |
| `SESSION_LIFETIME` | `120` | Dashboard session, মিনিট |
| `SESSION_ENCRYPT`, `SESSION_PATH`, `SESSION_DOMAIN` | `false`, `/`, `null` | সাধারণত বদলাবেন না |
| `SESSION_SECURE_COOKIE` | নেই | HTTPS-এ `true` দিন |
| `LOG_CHANNEL`, `LOG_STACK` | `stack`, `single` | প্রতিদিন আলাদা ফাইল চাইলে `LOG_STACK=daily` |
| `LOG_LEVEL` | `debug` | Production-এ `warning` |
| `LOG_DEPRECATIONS_CHANNEL` | `null` | সাধারণত বদলাবেন না |
| `APP_NAME`, `VITE_APP_NAME` | `TrackFlow` | নাম |
| `APP_LOCALE`, `APP_FALLBACK_LOCALE`, `APP_FAKER_LOCALE` | `en`, `en`, `en_US` | Dashboard শুধু ইংরেজিতে; বদলালে বাংলা হয় না |
| `APP_MAINTENANCE_DRIVER` | `file` | Maintenance mode |
| `APP_PREVIOUS_KEYS` | নেই | `APP_KEY` বদলানোর সময় (17.7) |
| `BCRYPT_ROUNDS` | `12` | Access key hash-এর শক্তি |
| `INERTIA_SSR_ENABLED` | নেই (`false`) | বন্ধ রাখুন; SSR সেটআপ করা নেই |
| `PHP_CLI_SERVER_WORKERS` | মন্তব্য করা | শুধু `php artisan serve`-এর জন্য |

<a id="s-17-6"></a>

### 17.6 Laravel-এর বাকি variable (সব ঐচ্ছিক)

এগুলো `config/` folder-এ আছে। সাধারণ ব্যবহারে কোনোটিই বদলাতে হয় না; `.env`-এ না থাকলে default কার্যকর হয়।

**TrackFlow-এর চালু অংশে প্রভাব ফেলতে পারে:**

| Variable | Default | উদ্দেশ্য ও কখন বদলাবেন |
|---|---|---|
| `DB_URL` | খালি | `DB_HOST` ইত্যাদির বদলে এক লাইনে সংযোগ; hosting দিলে |
| `DB_SOCKET` | খালি | Socket দিয়ে MySQL সংযোগ |
| `DB_CHARSET`, `DB_COLLATION` | `utf8mb4`, `utf8mb4_unicode_ci` | বদলাবেন না; বাংলা লেখা নষ্ট হতে পারে |
| `MYSQL_ATTR_SSL_CA` | খালি | দূরের MySQL-এ TLS সংযোগের CA ফাইল |
| `DB_QUEUE_CONNECTION`, `DB_QUEUE_TABLE`, `DB_QUEUE` | খালি, `jobs`, `default` | Database queue কোথায় থাকবে |
| `QUEUE_FAILED_DRIVER` | `database-uuids` | Failed job রাখার উপায়; Queue পেজ এটির ওপর নির্ভর করে |
| `DB_CACHE_CONNECTION`, `DB_CACHE_TABLE`, `DB_CACHE_LOCK_CONNECTION`, `DB_CACHE_LOCK_TABLE` | খালি, `cache`, খালি, খালি | Database cache কোথায় থাকবে |
| `REDIS_URL`, `REDIS_USERNAME` | খালি | এক লাইনে সংযোগ / Redis ACL user |
| `REDIS_DB`, `REDIS_CACHE_DB` | `0`, `1` | Redis-এর database নম্বর |
| `REDIS_PREFIX` | app-এর নাম থেকে | এক Redis একাধিক app ব্যবহার করলে |
| `REDIS_CLUSTER`, `REDIS_PERSISTENT` | `redis`, `false` | Cluster / স্থায়ী সংযোগ |
| `REDIS_MAX_RETRIES`, `REDIS_BACKOFF_ALGORITHM`, `REDIS_BACKOFF_BASE`, `REDIS_BACKOFF_CAP` | `3`, `decorrelated_jitter`, `100`, `1000` | Redis সংযোগে পুনঃচেষ্টা |
| `REDIS_QUEUE_CONNECTION`, `REDIS_CACHE_CONNECTION`, `REDIS_CACHE_LOCK_CONNECTION` | `default`, `cache`, `default` | কোন Redis সংযোগ ব্যবহৃত হবে |
| `SESSION_CONNECTION`, `SESSION_TABLE`, `SESSION_STORE` | খালি, `sessions`, খালি | Session কোথায় থাকবে |
| `SESSION_EXPIRE_ON_CLOSE` | `false` | `true` দিলে browser বন্ধ করলে access key আবার লাগে |
| `SESSION_HTTP_ONLY`, `SESSION_SAME_SITE`, `SESSION_PARTITIONED_COOKIE` | `true`, `lax`, `false` | Cookie-র নিরাপত্তা; বদলাবেন না |
| `LOG_DAILY_DAYS` | `14` | `LOG_STACK=daily` হলে কত দিনের log থাকবে |
| `LOG_DEPRECATIONS_TRACE` | `false` | শুধু programmer-এর জন্য |
| `APP_MAINTENANCE_STORE` | `database` | `APP_MAINTENANCE_DRIVER=cache` হলে |

**TrackFlow-এর কোনো feature ব্যবহার করে না। যেমন আছে তেমন রাখুন:**

| Variable | Default | কী জন্য |
|---|---|---|
| `MAIL_MAILER`, `MAIL_SCHEME`, `MAIL_URL`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME`, `MAIL_EHLO_DOMAIN`, `MAIL_SENDMAIL_PATH`, `MAIL_LOG_CHANNEL` | `MAIL_MAILER` = `log` | Email; TrackFlow email পাঠায় না |
| `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `AWS_DEFAULT_REGION`, `AWS_BUCKET`, `AWS_URL`, `AWS_ENDPOINT`, `AWS_USE_PATH_STYLE_ENDPOINT` | খালি; region `us-east-1`; path style `false` | Amazon S3 ইত্যাদি |
| `SQS_PREFIX`, `SQS_QUEUE`, `SQS_SUFFIX` | নমুনা URL, `default`, খালি | Amazon SQS queue |
| `BEANSTALKD_QUEUE`, `BEANSTALKD_QUEUE_HOST`, `BEANSTALKD_QUEUE_RETRY_AFTER` | `default`, `localhost`, `90` | Beanstalkd queue |
| `DYNAMODB_CACHE_TABLE`, `DYNAMODB_ENDPOINT` | `cache`, খালি | DynamoDB cache |
| `MEMCACHED_HOST`, `MEMCACHED_PORT`, `MEMCACHED_USERNAME`, `MEMCACHED_PASSWORD`, `MEMCACHED_PERSISTENT_ID` | `127.0.0.1`, `11211`, খালি | Memcached cache |
| `DB_FOREIGN_KEYS`, `DB_SSLMODE`, `DB_ENCRYPT`, `DB_TRUST_SERVER_CERTIFICATE` | `true`, `prefer`, `yes`, `false` | SQLite, PostgreSQL ও SQL Server; TrackFlow MySQL-এ পরীক্ষিত |
| `FILESYSTEM_DISK`, `BROADCAST_CONNECTION` | `local`, `log` | ফাইল রাখা ও live broadcast |
| `AUTH_GUARD`, `AUTH_MODEL`, `AUTH_PASSWORD_BROKER`, `AUTH_PASSWORD_RESET_TOKEN_TABLE`, `AUTH_PASSWORD_TIMEOUT` | Laravel-এর মান | Login-এর ভেতরের setting; বদলাবেন না |
| `SANCTUM_STATEFUL_DOMAINS`, `SANCTUM_TOKEN_PREFIX` | Laravel-এর মান | Sanctum token; TrackFlow নিজস্ব API key ব্যবহার করে |
| `POSTMARK_API_KEY`, `POSTMARK_MESSAGE_STREAM_ID`, `RESEND_API_KEY` | খালি | Email সেবা |
| `SLACK_BOT_USER_OAUTH_TOKEN`, `SLACK_BOT_USER_DEFAULT_CHANNEL` | খালি | Slack বার্তা |
| `LOG_SLACK_WEBHOOK_URL`, `LOG_SLACK_USERNAME`, `LOG_SLACK_EMOJI`, `PAPERTRAIL_URL`, `PAPERTRAIL_PORT`, `LOG_PAPERTRAIL_HANDLER`, `LOG_STDERR_FORMATTER`, `LOG_SYSLOG_FACILITY` | Laravel-এর মান | বাইরের log সেবা; `LOG_CHANNEL` বদলালে তবেই কার্যকর |
| `INERTIA_SSR_URL`, `INERTIA_SSR_HOT_URL`, `INERTIA_SSR_RUNTIME`, `INERTIA_SSR_TIMEOUT`, `INERTIA_SSR_THROW_ON_ERROR`, `INERTIA_SSR_ENSURE_BUNDLE_EXISTS`, `INERTIA_SSR_ENSURE_RUNTIME_EXISTS` | Package-এর মান | SSR; বন্ধ আছে |
| `INERTIA_DEVTOOLS_ENABLED`, `INERTIA_DEVTOOLS_GATE`, `INERTIA_DEVTOOLS_LIMIT`, `INERTIA_DEVTOOLS_TTL_HOURS`, `INERTIA_DEVTOOLS_PRUNE_INTERVAL_SECONDS` | `false`, খালি, `100`, `24`, `300` | Programmer-এর সরঞ্জাম; production-এ চালু করবেন না |
| `INERTIA_ENCRYPT_HISTORY`, `INERTIA_PRESERVE_BIG_INTEGERS` | `false`, `false` | Inertia-র ভেতরের আচরণ |

<a id="s-17-7"></a>

### 17.7 `APP_KEY` বদলানো

শুধু key ফাঁস হলে বদলান। পুরোনো key সরাসরি মুছলে সব token ও পরিচয় পড়া অসম্ভব হয়ে যায়।

1. Database ও `.env`-এর backup নিন।
2. বর্তমান `APP_KEY`-এর মান `APP_PREVIOUS_KEYS`-এ রাখুন।
3. `php artisan key:generate --show` দিয়ে নতুন key নিয়ে `APP_KEY`-তে বসান।
4. `php artisan optimize` ও `php artisan queue:restart`।
5. প্রতিটি integration-এর token **Edit** থেকে আবার দিন, যাতে নতুন key দিয়ে encrypt হয়।
6. Access key চালু থাকলে আবার key দিয়ে ঢুকতে হবে।

`APP_PREVIOUS_KEYS` অন্তত পরিচয় রাখার মেয়াদ (30 দিন) পর্যন্ত রাখুন।

---

<a id="ch-18"></a>

## অধ্যায় 18 — Database ও Backup

<a id="s-18-1"></a>

### 18.1 Table-এর তালিকা

| Table | কী থাকে |
|---|---|
| `business_accounts` | Website-এর মালিক অ্যাকাউন্ট; একটি default |
| `websites` | Website-এর setting; secret-এর শুধু hash |
| `website_domains` | অনুমোদিত domain |
| `integrations` | প্ল্যাটফর্মের অ্যাকাউন্ট |
| `integration_credentials` | Encrypted token |
| `tracking_pixels` | Pixel |
| `tracking_pixel_website` | কোন website কোন pixel-এ পাঠায় |
| `tracking_events` | Event; `user_data` encrypted |
| `event_deliveries` | প্রতি pixel-এ পাঠানোর ফল |
| `event_mappings`, `event_parameters` | Mapping ও তার parameter |
| `tracking_rules` | No-code rule |
| `tracking_logs` | প্রক্রিয়ার log |
| `failed_event_records` | ব্যর্থতার তালিকা |
| `api_keys` | API key-এর hash |
| `dashboard_access_settings` | Access mode ও access key-এর hash |
| `audit_logs` | পরিবর্তনের ইতিহাস |
| `analytics_daily` | দৈনিক যোগফল |
| `analytics_site_days`, `analytics_revenue` | প্রতি website-এর দৈনিক হিসাবের অবস্থা ও বিক্রির পরিমাণ |
| `ad_spend`, `exchange_rates` | বিজ্ঞাপনের খরচ ও মুদ্রার হার |
| `users` | Dashboard-এর account; 2FA secret encrypted |
| `app_settings`, `alert_states` | সতর্কবার্তা ও backup-এর setting ও অবস্থা |

বাকি table (`jobs`, `failed_jobs`, `job_batches`, `cache`, `cache_locks`, `sessions`, `migrations`, `password_reset_tokens`, `personal_access_tokens`) Laravel-এর। শেষের দুটি ও পুরোনো `analytics_days` ব্যবহৃত হয় না।

<a id="s-18-2"></a>

### 18.2 সম্পর্ক

```text
business_accounts ─< websites ─< website_domains
                        ├──< tracking_rules
                        ├──< event_mappings ─< event_parameters
                        ├──< api_keys
                        ├──< tracking_events ─< event_deliveries ─ failed_event_records
                        └──<> tracking_pixels >── integrations ─< integration_credentials
```

`─<` মানে একটির অধীনে অনেকগুলো; `<>` মানে দুদিকেই অনেক।

<a id="s-18-3"></a>

### 18.3 Migration command

| Command | কাজ |
|---|---|
| `php artisan migrate:status` | কোনগুলো চলেছে দেখায় |
| `php artisan migrate` | নতুন migration চালায় |
| `php artisan migrate --force` | Production-এ চালায় |

> [!WARNING]
> `php artisan migrate:fresh`, `migrate:refresh`, `migrate:reset` ও `db:wipe` **সব তথ্য মুছে ফেলে**। চালু system-এ কখনো চালাবেন না। যেকোনো migration-এর আগে backup নিন।

<a id="s-18-4"></a>

### 18.4 Backup

প্রতি রাতের স্বয়ংক্রিয় encrypted backup চালু করুন: [23.7](#s-23-7)। হাতে একটি নিতে MySQL-এর নিজস্ব সরঞ্জাম:

```bash
mkdir -p ~/trackflow-backups && chmod 700 ~/trackflow-backups
mysqldump --single-transaction --no-tablespaces -u trackflow -p trackflow > ~/trackflow-backups/trackflow-$(date +%F).sql
chmod 600 ~/trackflow-backups/*.sql
```

| | |
|---|---|
| কী করে | পুরো database একটি `.sql` ফাইলে লেখে; website চালু থাকে |
| সফল হলে | `tail -1` দিয়ে ফাইলের শেষ লাইনে `Dump completed` দেখা যায় |
| ব্যর্থ হলে | `Access denied` এলে user ও password দেখুন |

**`APP_KEY` আলাদা জায়গায় রাখুন।** Key ছাড়া backup-এর token পড়া যায় না; আবার key ও backup একসঙ্গে চুরি হলে সব token ফাঁস হয়।

<a id="s-18-5"></a>

### 18.5 Restore

1. Worker ও scheduler বন্ধ করুন (Supervisor: `sudo supervisorctl stop trackflow-worker:*`)।
2. Website সাময়িক বন্ধ: `php artisan down`। এ সময় নতুন event নেওয়া হয় না।
3. বর্তমান database-এর আরেকটি backup নিন।
4. Restore করুন (বর্তমান তথ্য বদলে যাবে):

```bash
mysql -u trackflow -p trackflow < ~/trackflow-backups/trackflow-2026-12-23.sql
```

5. `.env`-এ **backup-এর সময়কার** `APP_KEY` আছে কি না নিশ্চিত করুন।
6. `php artisan migrate --force`, তারপর `php artisan up`।
7. Worker চালু করুন: `sudo supervisorctl start trackflow-worker:*`
8. **Integrations** → **Test connection** দিয়ে token পড়া যাচ্ছে কি না দেখুন।

মাসে একবার আলাদা database-এ restore করে দেখুন backup আসলেই কাজ করে।

<a id="s-18-6"></a>

### 18.6 মেয়াদ ও log পরিষ্কার

Event, পরিচয় ও প্রক্রিয়ার log নিজে থেকে মোছে ([15.7](#s-15-7))। হাতে চালাতে:

```bash
php artisan trackflow:prune
```

`storage/logs/laravel.log` ফাইলটি নিজে ছোট হয় না। `.env`-এ `LOG_STACK=json` (বা `daily`) দিলে প্রতিদিন আলাদা ফাইল হয় এবং পুরোনোগুলো (default 14 দিন) মোছে।

<a id="s-18-7"></a>

### 18.7 Encryption ও backup-এর নিরাপত্তা

| তথ্য | কীভাবে থাকে |
|---|---|
| Platform token, webhook secret | `APP_KEY` দিয়ে encrypted |
| `user_data` | Encrypted |
| Website secret, API key, access key | শুধু hash; মূল মান ফেরত পাওয়া অসম্ভব |
| `custom_data`, URL, `context` | **সাধারণ লেখা** |

তাই backup-ও সংবেদনশীল। Encrypted disk বা encrypted ফাইলে রাখুন, public folder-এ কখনো নয়, এবং পুরোনো backup নিয়মিত মুছুন।

---

<a id="ch-19"></a>

## অধ্যায় 19 — API Documentation

<a id="s-19-1"></a>

### 19.1 Endpoint-এর তালিকা

| Method | URL | Authentication |
|---|---|---|
| POST | `/api/v1/collect` | Public site ID ও অনুমোদিত domain |
| GET | `/api/v1/sites/{publicId}/config` | লাগে না |
| POST | `/api/v1/events` | Secret key, বা `events:write` অনুমতির API key |
| GET | `/api/v1/events/{eventId}` | Secret key, বা `events:read` |
| GET | `/api/v1/stats` | Secret key, বা `stats:read` |
| POST | `/api/v1/track/{publicId}` | Secret key বা `events:write`; পুরোনো system-এর জন্য |
| GET | `/up` | লাগে না; health check |

Header: `Authorization: Bearer YOUR_KEY`। বিকল্প হিসেবে `X-Tracking-Key: YOUR_KEY`-ও চলে। Website নির্ধারিত হয় **key থেকে**; payload-এ website, pixel বা token বলে দেওয়া যায় না।

> [!WARNING]
> Secret key ও API key কখনো browser-এর JavaScript, mobile app বা public code-এ রাখবেন না।

<a id="s-19-2"></a>

### 19.2 POST /api/v1/events

**উদ্দেশ্য:** আপনার server থেকে event পাঠানো।

```bash
curl -X POST https://track.example.com/api/v1/events \
  -H "Authorization: Bearer YOUR_SECRET_KEY" \
  -H "Content-Type: application/json" \
  -d '{
    "event_name": "Purchase",
    "event_id": "ORDER-1001",
    "event_source_url": "https://shop.example.com/thank-you",
    "user_data": {
      "email": "buyer@example.com",
      "client_ip_address": "203.0.113.7",
      "client_user_agent": "Mozilla/5.0 ..."
    },
    "custom_data": { "value": 1499, "currency": "BDT", "order_id": "ORDER-1001" },
    "consent": { "marketing": true }
  }'
```

| Field | বাধ্যতামূলক? | নিয়ম |
|---|---|---|
| `event_name` | হ্যাঁ | সর্বোচ্চ 50 অক্ষর |
| `event_id` | হ্যাঁ | সর্বোচ্চ 128 অক্ষর, ফাঁকা জায়গা ছাড়া |
| `event_time` | না | Unix সেকেন্ড; সর্বোচ্চ 7 দিন পুরোনো, 5 মিনিটের বেশি ভবিষ্যৎ নয় |
| `event_source_url` | না | Meta, TikTok ও Snapchat-এর website event-এ দরকার |
| `action_source` | না | `website` (default), `app`, `phone_call`, `physical_store`, `email`, `chat`, `system_generated`, `business_messaging`, `other` |
| `user_data` | না | `email`, `phone`, `first_name`, `last_name`, `gender`, `date_of_birth`, `city`, `state`, `zip`, `country`, `external_id`, `client_ip_address`, `client_user_agent`, `fbp`, `fbc`, `ttclid`, `ttp`, `gclid`, `gbraid`, `wbraid`, `sc_click_id`, `sc_cookie1` |
| `custom_data` | `Purchase`-এ `value` লাগে | `value`, `currency`, `order_id`, `content_ids`, `content_name`, `contents` ও নিজের field |
| `consent` | না | `{"marketing": true/false, "analytics": true/false}` |

Email ও phone সাধারণ রূপে দিন; TrackFlow প্রতিটি প্ল্যাটফর্মের নিয়মে hash করে। `client_ip_address` ও `client_user_agent`-এ **visitor-এর** মান দিন, আপনার server-এর নয়।

**সফল উত্তর (202):**

```json
{ "accepted": true, "duplicate": false, "event_id": "ORDER-1001", "status": "accepted" }
```

`status`: `accepted`, `duplicate`, `ignored` (সঙ্গে `reason`) বা `invalid` (HTTP 422, সঙ্গে `errors`)। `reason`-এর সম্ভাব্য মান: `bot_filtered` (শুধু browser), `marketing_consent_denied`, `consent_required`, `event_disabled`, `validation_failed`, `url_not_allowed` (শুধু browser)।

**একসঙ্গে অনেক event:** `{"events": [ {...}, {...} ]}`, সর্বোচ্চ 20টি।

```json
{ "accepted": 2, "results": [
  { "event_id": "A-1", "status": "accepted" },
  { "event_id": "A-2", "status": "accepted" }
] }
```

> [!NOTE]
> `202` মানে TrackFlow event-টি **পেয়েছে**, প্ল্যাটফর্মে **পৌঁছেছে** এমন নয়। পৌঁছেছে কি না জানতে 19.3 ব্যবহার করুন।

<a id="s-19-3"></a>

### 19.3 GET /api/v1/events/{eventId}

**উদ্দেশ্য:** event-এর বর্তমান অবস্থা জানা।

```bash
curl https://track.example.com/api/v1/events/ORDER-1001 \
  -H "Authorization: Bearer YOUR_SECRET_KEY"
```

```json
{ "data": [ {
  "event_id": "ORDER-1001",
  "event_name": "Purchase",
  "status": "delivered",
  "source": "server",
  "received_at": "2026-12-23T10:00:00+00:00",
  "completed_at": "2026-12-23T10:00:01+00:00",
  "deliveries": [ {
    "platform": "meta", "status": "delivered", "attempts": 1,
    "delivered_at": "2026-12-23T10:00:01+00:00", "error": null
  } ]
} ] }
```

`data` একটি তালিকা, কারণ একই ID-তে ভিন্ন নামের event থাকতে পারে। না পেলে `404`, `Event not found.`

<a id="s-19-4"></a>

### 19.4 GET /api/v1/stats

**উদ্দেশ্য:** key-র website-এর পরিসংখ্যান।

```bash
curl "https://track.example.com/api/v1/stats?from=2026-12-01&to=2026-12-31" \
  -H "Authorization: Bearer YOUR_SECRET_KEY"
```

`from` ও `to` ঐচ্ছিক (`YYYY-MM-DD`); না দিলে গত 7 দিন। সর্বোচ্চ 366 দিন। উত্তরের `data`-তে থাকে: `from`, `to`, `timezone`, `totals`, `by_day`, `by_platform`, `by_event`। `totals`-এ `total`, `delivered`, `failed`, `pending`, `skipped`, `conversions`, `browser`, `server`, `delivery_rate`।

<a id="s-19-5"></a>

### 19.5 POST /api/v1/collect

SDK এটি ব্যবহার করে; সাধারণত আপনাকে সরাসরি ডাকতে হয় না। Body-তে `site_id` ও `events` (1–20টি)। `Origin` বা `Referer` header-এর domain অনুমোদিত হতে হবে। প্রতিটি event-এ `event_source_url` বাধ্যতামূলক এবং সেটিও অনুমোদিত domain-এর হতে হবে।

```bash
curl -X POST https://track.example.com/api/v1/collect \
  -H "Origin: https://shop.example.com" \
  -H "Content-Type: text/plain" \
  -A "Mozilla/5.0 (test)" \
  -d '{"site_id":"PUBLIC_SITE_ID","events":[{"event_name":"PageView","event_id":"manual-1","event_source_url":"https://shop.example.com/"}]}'
```

`-A` না দিলে curl-কে bot ধরে `ignored` করা হয়। সফল উত্তর 19.2-এর batch-এর মতো।

<a id="s-19-6"></a>

### 19.6 GET /api/v1/sites/{publicId}/config

SDK-এর জন্য public setting: স্বয়ংক্রিয় tracking, consent mode, attribution, currency, চালু rule। এতে integration বা token-এর কোনো তথ্য থাকে না। এক মিনিট cache হয়।

```bash
curl https://track.example.com/api/v1/sites/PUBLIC_SITE_ID/config
```

<a id="s-19-7"></a>

### 19.7 POST /api/v1/track/{publicId}

পুরোনো একক-event endpoint। Body ও উত্তর 19.2-এর একক event-এর মতো। URL-এর public ID ও key একই website-এর হতে হবে। নতুন কাজে `/api/v1/events` ব্যবহার করুন।

```bash
curl -X POST https://track.example.com/api/v1/track/PUBLIC_SITE_ID \
  -H "X-Tracking-Key: YOUR_SECRET_KEY" \
  -H "Content-Type: application/json" \
  -d '{"event_name":"Lead","event_id":"lead-501"}'
```

<a id="s-19-8"></a>

### 19.8 Error code

| HTTP | অর্থ | কী করবেন |
|---|---|---|
| 400 | Body সঠিক JSON নয় (`/collect`) | JSON যাচাই করুন |
| 401 | Key নেই বা ভুল | Header ও key দেখুন |
| 403 | অনুমতি নেই, domain অননুমোদিত বা website inactive | `message` পড়ুন |
| 404 | Website বা event নেই | ID দেখুন |
| 413 | 64 KB-র বেশি | ছোট batch পাঠান |
| 422 | তথ্য ভুল | `errors` পড়ুন |
| 429 | সীমার বেশি request | `Retry-After` সেকেন্ড অপেক্ষা করুন |
| 5xx | Server-এর সমস্যা | একই `event_id` দিয়ে আবার পাঠান; duplicate হবে না |

---

<a id="ch-20"></a>

## অধ্যায় 20 — Troubleshooting

<a id="s-20-1"></a>

### 20.1 প্রথমে এই চারটি দেখুন

```bash
php artisan about                    # Application চলছে কি না
php artisan migrate:status           # Database সংযোগ ও table
tail -n 50 storage/logs/laravel.log  # সাম্প্রতিক ত্রুটি
php artisan trackflow:access         # Dashboard access
```

এরপর dashboard-এর **Queue** পেজ, আর নির্দিষ্ট event-এর সমস্যায় **Event logs** → event → **Log**।

<a id="s-20-2"></a>

### 20.2 Dashboard খোলে না

- **লক্ষণ:** "This site can't be reached" বা `500`।
- **সম্ভাব্য কারণ:** Server বন্ধ, database সংযোগ নেই, বা `storage`-এ লেখার অনুমতি নেই।
- **যাচাই:** `curl -I http://127.0.0.1:8000/up` এবং `tail -n 50 storage/logs/laravel.log`
- **সমাধান:**
  1. Development-এ `php artisan serve` চালান; production-এ `sudo systemctl status nginx php8.4-fpm mysql`।
  2. Log-এ `Connection refused` থাকলে MySQL চালু করুন।
  3. `Permission denied` থাকলে [3.5](#s-3-5)-এর permission command চালান।
  4. `No application encryption key` থাকলে `APP_KEY` দেখুন।
- **নিশ্চিতকরণ:** `/up` থেকে `200` আসে এবং Overview খোলে।

<a id="s-20-3"></a>

### 20.3 "Access not allowed" (IP blocked)

- **লক্ষণ:** "This dashboard does not accept visitors from your network."
- **সম্ভাব্য কারণ:** আপনার IP বদলেছে, বা proxy বিশ্বস্ত তালিকায় নেই।
- **যাচাই:** `php artisan trackflow:access`
- **সমাধান:**
  1. `php artisan trackflow:access allowlist --ip=আপনার-IP` (আগের সব IP-সহ দিন)।
  2. Cloudflare বা proxy থাকলে [14.7](#s-14-7)।
- **নিশ্চিতকরণ:** পেজ reload করলে dashboard আসে।

<a id="s-20-4"></a>

### 20.4 LAN-এর অন্য কম্পিউটার থেকে খোলে না

- **লক্ষণ:** নিজের কম্পিউটারে খোলে, অন্যটিতে নয়; অথবা design ছাড়া সাদা পেজ।
- **সম্ভাব্য কারণ:** `serve` শুধু `127.0.0.1`-এ শুনছে, firewall, বা `public/hot` আছে।
- **যাচাই:** `ss -ltn | grep 8000` এবং `ls public/hot`
- **সমাধান:**
  1. `php artisan serve --host=0.0.0.0 --port=8000`
  2. `npm run dev` বন্ধ করুন, `public/hot` থাকলে মুছুন, `npm run build` চালান।
  3. Firewall-এ LAN থেকে port খুলুন: `sudo ufw allow from 192.168.0.0/16 to any port 8000`
- **নিশ্চিতকরণ:** `ss`-এ `0.0.0.0:8000` দেখা যায় ও অন্য কম্পিউটারে খোলে।

<a id="s-20-5"></a>

### 20.5 Access key কাজ করে না

- **লক্ষণ:** "That key is not correct." বা অনেক চেষ্টার পর `429`।
- **সম্ভাব্য কারণ:** Key বদলানো হয়েছে, copy-তে ফাঁকা জায়গা, বা মিনিটে 5 বারের বেশি চেষ্টা।
- **যাচাই:** `php artisan trackflow:access`; **Access key** কলামে `on`।
- **সমাধান:** এক মিনিট অপেক্ষা করে আবার চেষ্টা করুন। না হলে `php artisan trackflow:access --disable-key`, তারপর **Settings**-এ নতুন key।
- **নিশ্চিতকরণ:** নতুন key দিয়ে private window থেকে ঢোকা যায়।

<a id="s-20-6"></a>

### 20.6 সাদা পেজ বা design নেই (Vite)

- **লক্ষণ:** সাদা পেজ, design ছাড়া লেখা, বা `Vite manifest not found`।
- **সম্ভাব্য কারণ:** Build হয়নি, পুরোনো `public/hot`, বা `npm run dev` চলার সময় `localhost` দিয়ে খোলা।
- **যাচাই:** `ls public/hot public/build/manifest.json` ও browser Console।
- **সমাধান:**
  1. `npm run dev` ব্যবহার না করলে `public/hot` মুছুন।
  2. `npm run build`
  3. `npm run dev` চললে `http://127.0.0.1:8000` দিয়ে খুলুন।
- **নিশ্চিতকরণ:** Console-এ লাল error নেই।

<a id="s-20-7"></a>

### 20.7 Tracking script load হয় না

- **লক্ষণ:** Console-এ `TrackFlow is not defined`।
- **সম্ভাব্য কারণ:** Snippet-এর ঠিকানা ভুল (`127.0.0.1`), `https` পেজে `http` script, CSP বা ad blocker।
- **যাচাই:** `curl -I https://track.example.com/tracker.js` এবং Network tab।
- **সমাধান:** `TRACKFLOW_PUBLIC_URL` ঠিক করে নতুন snippet বসান; 404 হলে `npm run build:sdk`; CSP থাকলে ঠিকানা যোগ করুন; ad blocker বন্ধ করে দেখুন।
- **নিশ্চিতকরণ:** Console-এ `TrackFlow.version` লিখলে `1.0.0`-এর মতো সংখ্যা আসে।

<a id="s-20-8"></a>

### 20.8 CORS error

- **লক্ষণ:** Console-এ `blocked by CORS policy`।
- **সম্ভাব্য কারণ:** TrackFlow-এর CORS আগে থেকেই `/collect` ও `/config`-এর জন্য ঠিক করা। সাধারণত আসল কারণ অন্য: server `500` দিয়েছে, nginx বা firewall আটকেছে, অথবা কেউ browser থেকে private API (`/api/v1/events`) ডাকছেন।
- **যাচাই:** `curl -i -H "Origin: https://shop.example.com" https://track.example.com/api/v1/sites/PUBLIC_SITE_ID/config`
- **সমাধান:** উত্তরে `Access-Control-Allow-Origin` না থাকলে proxy বা firewall দেখুন। Private API browser থেকে ডাকবেন না; SDK ব্যবহার করুন।
- **নিশ্চিতকরণ:** Network tab-এ `collect` → `202`।

<a id="s-20-9"></a>

### 20.9 Website ID ভুল

- **লক্ষণ:** `404`, `Unknown website.`
- **সম্ভাব্য কারণ:** পুরোনো Public ID, copy-র ভুল, বা website **Inactive**।
- **যাচাই:** Snippet-এর `data-site-id` ও **Keys** tab-এর **Public ID** মেলান।
- **সমাধান:** **Install** থেকে snippet আবার copy করুন; বন্ধ থাকলে **Activate**; website-এর cache মুছুন।
- **নিশ্চিতকরণ:** `config` request `200` দেয়।

<a id="s-20-10"></a>

### 20.10 Domain যাচাই ব্যর্থ

- **লক্ষণ:** "The verification token was not found..." বা "The website could not be reached over https."
- **সম্ভাব্য কারণ:** DNS এখনো ছড়ায়নি, token ভুল জায়গায়, website-এ HTTPS নেই, বা website redirect করে।
- **যাচাই:** `dig +short TXT example.com` অথবা `curl https://example.com/.well-known/trackflow-verification.txt`
- **সমাধান:** DNS হলে কয়েক ঘণ্টা অপেক্ষা করুন। TrackFlow redirect অনুসরণ করে না, তাই ফাইল ও meta tag ওই domain-এ সরাসরি থাকতে হবে; নইলে DNS পদ্ধতি নিন। Private IP-র website যাচাই করা যায় না।
- **নিশ্চিতকরণ:** **Verify** চাপলে **Verified by ...** আসে।

<a id="s-20-11"></a>

### 20.11 Event আসে না

- **লক্ষণ:** Website চলছে, কিন্তু **Event logs** খালি।
- **সম্ভাব্য কারণ:** Domain অননুমোদিত (403), consent opt-in, bot filter, event বন্ধ, বা "Accept verified domains only" চালু কিন্তু domain যাচাই হয়নি।
- **যাচাই:** Browser → F12 → Network → `collect` → Response।
- **সমাধান:** Response-এর `message` বা `reason` দেখে [6.9](#s-6-9)-এর table অনুসরণ করুন।
- **নিশ্চিতকরণ:** Response-এ `"status":"accepted"` এবং log-এ নতুন event।

<a id="s-20-12"></a>

### 20.12 Queue কাজ করছে না

- **লক্ষণ:** Event **Queued** বা **Stored**-এ আটকে আছে।
- **সম্ভাব্য কারণ:** Worker বন্ধ, অথবা worker ভুল queue বা connection-এ চলছে।
- **যাচাই:** **Queue** পেজ; `ps aux | grep queue:work`; Supervisor হলে `sudo supervisorctl status`।
- **সমাধান:**
  1. `php artisan queue:work` চালান বা Supervisor চালু করুন।
  2. `TRACKING_QUEUE_*` বদলে থাকলে `--queue=` দিন ([16.6](#s-16-6))।
  3. সারিতে জমে থাকা event worker চালু হলেই প্রক্রিয়া হয়। সারি থেকে হারিয়ে যাওয়া event প্রায় এক ঘণ্টা পর `trackflow:sweep` আবার তুলে দেয়; এজন্য Scheduler চালু থাকতে হবে।
- **নিশ্চিতকরণ:** **Queue worker: Running** ও **Events in progress** কমছে।

<a id="s-20-13"></a>

### 20.13 Meta token অবৈধ

- **লক্ষণ:** Error `190`।
- **সম্ভাব্য কারণ:** Token বাতিল, মেয়াদ শেষ, বা আংশিক copy।
- **যাচাই:** **Integrations** → **Test connection**।
- **সমাধান:** Events Manager-এ নতুন token → **Edit** → **Access token** → **Save changes** → test event → **Failed events** থেকে **Retry**।
- **নিশ্চিতকরণ:** Test event **Delivered** এবং Meta-র Test events-এ দৃশ্যমান।

<a id="s-20-14"></a>

### 20.14 Meta pixel-এর অনুমতি নেই

- **লক্ষণ:** Error `100`, "This token has no access to the pixel, or the pixel ID is wrong..."
- **সম্ভাব্য কারণ:** Token ও pixel আলাদা Business বা dataset-এর, অথবা ID ভুল।
- **যাচাই:** Events Manager-এ dataset-এর ID ও TrackFlow-র ID অঙ্কে অঙ্কে মেলান।
- **সমাধান:** **ওই dataset খুলে** তার **Settings → Conversions API** থেকে token বানিয়ে বসান। System User token হলে তাকে dataset-এ অনুমতি দিন।
- **নিশ্চিতকরণ:** Test event **Delivered**। শুধু **Not confirmed** দেখালে সেটি ব্যর্থতা নয়।

<a id="s-20-15"></a>

### 20.15 Event দুবার গণনা হচ্ছে

- **লক্ষণ:** বিক্রির চেয়ে `Purchase` বেশি, বা প্রতি পেজে দুটি `PageView`।
- **সম্ভাব্য কারণ:** Browser ও server-এ ভিন্ন `event_id`, snippet দুবার বসানো, একই কাজে দুটি rule, বা `pageView()` বাড়তি ডাকা।
- **যাচাই:** **Event logs**-এ দুটি event-এর ID তুলনা করুন।
- **সমাধান:** Order নম্বরকে `event_id` করুন; বাড়তি rule বা code সরান; [অধ্যায় 11](#ch-11) পড়ুন।
- **নিশ্চিতকরণ:** একটি event ও **Duplicates: 1 ignored**।

<a id="s-20-16"></a>

### 20.16 Mapping কাজ করছে না

- **লক্ষণ:** **No destination** বা ভুল নামে যাচ্ছে।
- **সম্ভাব্য কারণ:** শর্ত মেলেনি, বানান আলাদা, Google-এ mapping নেই, বা pixel-এ website টিক দেওয়া নেই।
- **যাচাই:** Event → **Log**; প্রতিটি pixel-এর পাশে কারণ লেখা থাকে।
- **সমাধান:** [9.9](#s-9-9)-এর table; ঠিক করে event-এ **Replay** চাপুন।
- **নিশ্চিতকরণ:** **Deliveries**-এ সঠিক `sent as ...`।

<a id="s-20-17"></a>

### 20.17 API timeout

- **লক্ষণ:** `connection_error`, বা আপনার server থেকে TrackFlow ডাকতে দেরি।
- **সম্ভাব্য কারণ:** Outgoing internet বা firewall, DNS, বা প্ল্যাটফর্মের সাময়িক সমস্যা।
- **যাচাই:** `curl -I --max-time 10 https://graph.facebook.com`
- **সমাধান:** Firewall-এ outgoing 443 খুলুন; প্ল্যাটফর্মের status পেজ দেখুন। TrackFlow সংযোগে 5 ও মোট 15 সেকেন্ড অপেক্ষা করে, তারপর নিজে আবার চেষ্টা করে।
- **নিশ্চিতকরণ:** **Retrying** থেকে **Delivered** হয়।

<a id="s-20-18"></a>

### 20.18 Redis সংযোগ ব্যর্থ

- **লক্ষণ:** `Connection refused [tcp://127.0.0.1:6379]`, Queue পেজে **Unreachable**।
- **সম্ভাব্য কারণ:** Redis বন্ধ, বা host/password ভুল।
- **যাচাই:** `redis-cli ping`
- **সমাধান:** `sudo systemctl start redis-server`; `.env`-এর `REDIS_*` দেখুন। তাৎক্ষণিক সমাধান হিসেবে `QUEUE_CONNECTION=database`, `CACHE_STORE=database`, তারপর `php artisan config:clear` ও worker restart।
- **নিশ্চিতকরণ:** `PONG` এবং Queue পেজে **Reachable**।

<a id="s-20-19"></a>

### 20.19 Scheduler চলছে না

- **লক্ষণ:** Queue পেজে **Scheduler: Not running**।
- **সম্ভাব্য কারণ:** cron নেই, ভুল path, বা `schedule:work` বন্ধ।
- **যাচাই:** `php artisan schedule:list` ও `sudo crontab -u www-data -l`
- **সমাধান:** [3.8](#s-3-8)-এর cron লাইন যোগ করুন, বা development-এ `php artisan schedule:work`।
- **নিশ্চিতকরণ:** দুই-তিন মিনিটের মধ্যে **Running**।

<a id="s-20-20"></a>

### 20.20 Failed job জমছে

- **লক্ষণ:** Queue পেজের **Failed jobs**-এ সারি।
- **সম্ভাব্য কারণ:** Database বিচ্ছিন্ন, পুরোনো code-এর worker, বা migration বাকি।
- **যাচাই:** `php artisan queue:failed` ও **Error** কলাম।
- **সমাধান:** কারণ ঠিক করুন → `php artisan queue:restart` → worker চালু → `php artisan queue:retry all`।
- **নিশ্চিতকরণ:** তালিকা খালি।

<a id="s-20-21"></a>

### 20.21 Database migration সমস্যা

- **লক্ষণ:** `Base table or view not found` বা `Table already exists`।
- **সম্ভাব্য কারণ:** Migration চালানো হয়নি, ভুল database, বা আগের migration মাঝপথে থেমেছে।
- **যাচাই:** `php artisan migrate:status` ও `.env`-এর `DB_DATABASE`।
- **সমাধান:** Backup নিন → `php artisan migrate`। `Table already exists` এলে নিজে table মুছবেন না; আগে দেখুন তাতে তথ্য আছে কি না, প্রয়োজনে backup থেকে ফিরুন।
- **নিশ্চিতকরণ:** সব সারিতে `Ran`।

<a id="s-20-22"></a>

### 20.22 Token "could not be decrypted" বা "MAC is invalid"

- **লক্ষণ:** `DecryptException` বা `The MAC is invalid`।
- **সম্ভাব্য কারণ:** `APP_KEY` বদলেছে।
- **যাচাই:** পুরোনো `.env` বা password manager-এর key-র সঙ্গে মেলান।
- **সমাধান:** পুরোনো key ফিরিয়ে দিন, বা `APP_PREVIOUS_KEYS`-এ রাখুন। Key চিরতরে হারালে সব token আবার দিতে হবে।
- **নিশ্চিতকরণ:** **Test connection** কাজ করে।

---

<a id="ch-21"></a>

## অধ্যায় 21 — Daily Operations ও Maintenance

<a id="s-21-1"></a>

### 21.1 প্রতিদিন (প্রায় 5 মিনিট)

- [ ] **Queue:** worker ও scheduler **Running**; **Events in progress** ক্রমাগত বাড়ছে না।
- [ ] **Failed events:** নতুন ব্যর্থতার কারণ দেখুন, ঠিক করে **Retry**।
- [ ] **Overview:** event-এর সংখ্যা স্বাভাবিক কি না। হঠাৎ শূন্য মানে snippet বা server-এর সমস্যা।
- [ ] **Platform delivery rate:** হঠাৎ কমলে **Integrations** দেখুন।
- [ ] Backup তৈরি হয়েছে কি না।

<a id="s-21-2"></a>

### 21.2 প্রতি সপ্তাহে

- [ ] **Integrations:** **Last success** সাম্প্রতিক কি না, **Error history** আছে কি না।
- [ ] প্ল্যাটফর্মের Events Manager-এ event পৌঁছাচ্ছে কি না মিলিয়ে দেখুন।
- [ ] **Settings** → **Audit log:** অচেনা পরিবর্তন বা `access.key_rejected` আছে কি না।
- [ ] Server-এর disk ও memory: `df -h`, `free -h`।
- [ ] `storage/logs/laravel.log`-এ বারবার আসা ত্রুটি।

<a id="s-21-3"></a>

### 21.3 প্রতি মাসে

- [ ] একটি backup আলাদা database-এ restore করে পরীক্ষা।
- [ ] Allowlist থেকে পুরোনো IP সরান; অব্যবহৃত API key **Revoke**।
- [ ] **Event manager:** অপ্রয়োজনীয় event বন্ধ করুন।
- [ ] Retention-এর দিন এখনো ঠিক আছে কি না।
- [ ] একটি event-এর **Request payload** খুলে সংবেদনশীল তথ্য যাচ্ছে কি না দেখুন।
- [ ] নিরাপত্তা হালনাগাদ যাচাই: `composer audit` ও `npm audit`।
- [ ] প্রতিষ্ঠানের নীতি অনুযায়ী token ও access key বদলান ([14.10](#s-14-10))।

<a id="s-21-4"></a>

### 21.4 Application হালনাগাদ

1. Database ও `.env`-এর backup নিন।
2. নতুন code আনুন।
3. চালান:

```bash
php artisan down
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan optimize
php artisan up
php artisan queue:restart
```

4. **Queue** পেজ দেখুন ও একটি test event পাঠান।

> [!NOTE]
> `php artisan down` চলাকালে API `503` দেয়। Website-এর SDK কিছুক্ষণ আবার চেষ্টা করে, তবে visitor পেজ ছেড়ে গেলে event হারাতে পারে। তাই কম traffic-এর সময় বেছে নিন।

<a id="s-21-5"></a>

### 21.5 স্বয়ংক্রিয় সতর্কবার্তা

TrackFlow ব্যর্থতায় email বা SMS পাঠায় **না**। তাই dashboard নিয়মিত দেখুন, এবং যেকোনো uptime monitor দিয়ে `https://track.example.com/up` পর্যবেক্ষণ করুন। `/up` শুধু application চলছে কি না জানায়; queue-এর অবস্থা জানায় না।

---

<a id="ch-22"></a>

## অধ্যায় 22 — Glossary ও Quick Reference

<a id="s-22-1"></a>

### 22.1 শব্দকোষ

| শব্দ | অর্থ |
|---|---|
| **Access key** | Dashboard-এ ঢোকার গোপন key (`tfdk_`) |
| **Adapter** | নির্দিষ্ট প্ল্যাটফর্মের ভাষায় event অনুবাদ ও পাঠানোর code |
| **Allowlist** | অনুমোদিত তালিকা |
| **API** | দুই software-এর কথা বলার নির্ধারিত নিয়ম |
| **Attribution** | কোন campaign-এর কৃতিত্ব, তা ঠিক করা |
| **CIDR** | IP-র একটি পরিসর লেখার উপায়, যেমন `192.168.1.0/24` |
| **Click ID** | বিজ্ঞাপনে ক্লিকের পরিচয়, যেমন `gclid`, `fbclid` |
| **Consent** | Visitor-এর সম্মতি |
| **Conversion** | ব্যবসার জন্য মূল্যবান কাজ, যেমন বিক্রি |
| **CORS** | এক website থেকে অন্য ঠিকানায় request-এর browser নিয়ম |
| **cron** | Linux-এর সময়মতো কাজ চালানোর ব্যবস্থা |
| **Dataset** | Meta-র pixel-এর নতুন নাম |
| **Deduplication** | একই event একবারই গণনা |
| **Encryption** | তথ্য এমনভাবে লেখা যে key ছাড়া পড়া যায় না |
| **Endpoint** | API-র একটি নির্দিষ্ট ঠিকানা |
| **Hash** | একমুখী সংকেত; মূল মান সরাসরি ফেরত আনা যায় না, তবে মিলিয়ে চেনা যায় |
| **Migration** | Database-এর table তৈরি বা বদলের ধাপ |
| **OAuth / Refresh token** | Password ছাড়া Google-এর অনুমতি / নতুন access পাওয়ার দীর্ঘমেয়াদি token |
| **PII** | ব্যক্তিকে চেনা যায় এমন তথ্য |
| **Public ID** | Website-এর প্রকাশ্য পরিচয় |
| **Rate limit** | নির্দিষ্ট সময়ে সর্বোচ্চ request |
| **Replay / Retry** | সব জায়গায় আবার পাঠানো / শুধু ব্যর্থ জায়গায় আবার পাঠানো |
| **Retention** | তথ্য রাখার মেয়াদ |
| **Secret key** | Server API-র গোপন key (`tfsk_`) |
| **SPA** | Reload ছাড়া পেজ বদলানো website |
| **Supervisor** | Worker সবসময় চালু রাখার program |
| **UTM** | Link-এর campaign তথ্য, যেমন `utm_source` |
| **Webhook** | ঘটনা ঘটলে নিজে থেকে অন্য ঠিকানায় পাঠানো বার্তা |

<a id="s-22-2"></a>

### 22.2 দরকারি command

| কাজ | Command |
|---|---|
| Server চালু (development) | `php artisan serve` |
| Worker চালু | `php artisan queue:work` |
| Worker restart | `php artisan queue:restart` |
| Scheduler (development) | `php artisan schedule:work` |
| Scheduled কাজের তালিকা | `php artisan schedule:list` |
| Dashboard access দেখা | `php artisan trackflow:access` |
| LAN-এ ফেরানো | `php artisan trackflow:access lan` |
| হারানো কাজ উদ্ধার | `php artisan trackflow:sweep` |
| Analytics হালনাগাদ | `php artisan trackflow:aggregate` |
| Google-এর ফল আনা | `php artisan trackflow:confirm` |
| মেয়াদ পেরোনো তথ্য মোছা | `php artisan trackflow:prune` |
| TrackFlow-এর setting দেখা | `php artisan config:show tracking` |
| Frontend ও SDK build | `npm run build` |
| Migration-এর অবস্থা | `php artisan migrate:status` |
| Automated test | `php artisan test`, `npm run test:sdk`, `npm run test:e2e` |
| Production-এর প্রস্তুতি পরীক্ষা | `php artisan trackflow:doctor --production` |
| Encrypted backup | `php artisan trackflow:backup` |
| Account | `php artisan trackflow:user` |

`php artisan test` memory-র SQLite ব্যবহার করে এবং বাইরের কোনো প্ল্যাটফর্মে কিছু পাঠায় না। এটি development-এ চালান; আগে `php artisan config:clear` দিন, যাতে cache করা configuration-এর কারণে আসল database ব্যবহৃত না হয়।

<a id="s-22-3"></a>

### 22.3 গুরুত্বপূর্ণ ঠিকানা ও ফাইল

| কী | কোথায় |
|---|---|
| Dashboard (development) | `http://127.0.0.1:8000` |
| SDK | `/tracker.js` |
| Health check | `/up`, বিস্তারিত: `/api/v1/health` ([23.6](#s-23-6)) |
| Configuration | `.env`, `config/tracking.php` |
| Error log | `storage/logs/laravel.log` |
| SDK-এর source | `resources/sdk/tracker.js` |
| ইংরেজি প্রযুক্তিগত নথি | `docs/` folder; সূচি [docs/OVERVIEW.md](docs/OVERVIEW.md) |

<a id="s-22-4"></a>

### 22.4 দ্রুত setup-এর তালিকা

- [ ] `composer install`, `npm install`
- [ ] `.env` তৈরি, `php artisan key:generate`, `DB_*`
- [ ] `TRACKFLOW_REPORTING_TIMEZONE=Asia/Dhaka`
- [ ] `php artisan migrate --seed`, `npm run build`
- [ ] `serve`, `queue:work`, `schedule:work` চালু
- [ ] Website যোগ, secret key সংরক্ষণ
- [ ] Integration ও pixel (**Test** mode)
- [ ] Test event প্ল্যাটফর্মে দেখা গেছে
- [ ] Snippet বসানো, `PageView` এসেছে
- [ ] Pixel → **Production**

<a id="s-22-5"></a>

### 22.5 Production-এর আগে শেষ তালিকা

- [ ] `APP_ENV=production`, `APP_DEBUG=false`
- [ ] HTTPS চালু, `SESSION_SECURE_COOKIE=true`
- [ ] `TRACKFLOW_PUBLIC_URL` সঠিক
- [ ] nginx-এর `root` = `public`
- [ ] `public/hot` নেই
- [ ] Supervisor ও cron চালু; **Queue** পেজে দুটিই **Running**
- [ ] Owner account, দুই ধাপের login ও **IP allowlist** চালু
- [ ] `php artisan trackflow:doctor`-এ কোনো FAIL নেই
- [ ] বাইরের network থেকে dashboard `403`, কিন্তু `/tracker.js` `200`
- [ ] Proxy থাকলে `TRACKFLOW_TRUSTED_PROXIES`
- [ ] স্বয়ংক্রিয় backup ও আলাদা জায়গায় `APP_KEY`
- [ ] প্রতিটি প্ল্যাটফর্মে live test event যাচাই
- [ ] Consent banner ও privacy notice
- [ ] স্বাস্থ্যসেবার website হলে [অধ্যায় 15](#ch-15)-এর নীতি ও লিখিত অনুমোদন

<a id="s-22-6"></a>

### 22.6 যেসব সুবিধা বর্তমানে নেই

| প্রত্যাশিত সুবিধা | বাস্তবতা |
|---|---|
| SMS সতর্কবার্তা | নেই; email ও webhook আছে |
| প্ল্যাটফর্ম থেকে নিজে নিজে খরচ আনা | নেই; হাতে বা CSV দিয়ে দিন |
| প্রতি campaign-এর ROAS | নেই; website-এর মোট হিসাব আছে |
| Mobile SDK | নেই; [23.16](#s-23-16) |
| Shopify app | নেই; snippet ও server API ব্যবহার করুন |
| Refund পাঠানো | নেই |
| Email দিয়ে password ফেরত | নেই; owner বা server-এর command |

নতুন সুবিধাগুলো [অধ্যায় 23](#ch-23)-এ।

---

<a id="ch-23"></a>

## অধ্যায় 23 — Login, গোপনীয়তা ও নতুন সুবিধা

এই অধ্যায়ের সুবিধাগুলো শুরুতে বন্ধ থাকে বা কিছু বদলায় না, যতক্ষণ আপনি চালু না করেন। আগের snippet, API ও SDK আগের মতোই চলে।

<a id="s-23-1"></a>

### 23.1 Login চালু করা

প্রথম owner শুধু server-এর command থেকে বানানো যায়, যাতে খোলা dashboard অন্য কেউ দখল করতে না পারে। Command password জিজ্ঞেস করবে:

```bash
php artisan trackflow:user owner you@example.com
```

এই মুহূর্ত থেকে সবাইকে login করতে হবে। এর আগে পর্যন্ত আগের মতোই network ও access key-ই একমাত্র তালা।

| ভূমিকা | কী পারে |
|---|---|
| **Owner** | সবকিছু, ব্যবহারকারী ও dashboard access-সহ |
| **Admin** | Website, integration, rule ও event; ব্যবহারকারী ও access setting নয় |
| **Viewer** | শুধু দেখা |

- **ব্যবহারকারী যোগ:** **Users** → **Add user**। একটি temporary password একবারই দেখাবে; প্রথম login-এ তাঁকে নিজের password দিতে হবে।
- **দুই ধাপের login:** **My account** → **Two-factor login** → **Set up**। Authenticator app দিয়ে QR scan করে 6 অঙ্কের code দিন। Recovery code-গুলো নিরাপদ জায়গায় রাখুন; প্রতিটি একবার কাজ করে।
- **Password বা ফোন হারালে:** owner **Reset login** চাপবেন। Owner নিজে আটকে গেলে server-এ চালান `php artisan trackflow:user reset you@example.com`।

<a id="s-23-2"></a>

### 23.2 হাসপাতালের জন্য Healthcare privacy mode

Website → **Privacy** tab → **Healthcare privacy mode**। এটি browser ও server দুই জায়গাতেই কাজ করে।

![Privacy tab](docs/images/privacy-tab.png)

| বিষয় | চালু থাকলে |
|---|---|
| সম্মতি | Visitor রাজি না হলে কিছুই যায় না |
| Email, ফোন, নাম, জন্মতারিখ, customer ID | জমা হয় না, পাঠানোও হয় না |
| পেজের address | শুধু domain; **Paths to keep**-এ লেখা পেজের path থাকে |
| Title, referrer, URL parameter, UTM | বাদ |
| Event | শুধু **Allowed events**-এর তালিকা; শুরুতে `PageView` ও `Contact` |
| `custom_data` | শুধু **Custom data to keep**-এর field |
| Cookie, form, click ও product tracking | বন্ধ |
| Ad click ID | বন্ধ; আইনি পরামর্শের পর চালু করা যায় |

> [!WARNING]
> IP address ও browser-এর নাম তখনও জমা হয় ও পাঠানো হয়, কারণ Meta-র মতো প্ল্যাটফর্ম এগুলো ছাড়া event নেয় না। প্রতিটি pixel-এ **Send the visitor's IP address** ও **Send the browser's user agent** বন্ধ করা যায়; তখন Meta, TikTok ও Snapchat event-টি নাও নিতে পারে এবং কারণসহ **Skipped** দেখাবে। প্ল্যাটফর্ম স্বাস্থ্য-সংক্রান্ত event ফিরিয়ে দিলে TrackFlow নাম বদলে বা আড়াল করে আবার পাঠায় না।

Mode চালুর আগে জমা হওয়া event retry বা replay করলেও একই নিয়মে ছেঁকে পাঠানো হয়। তবে আগের জমা তথ্য database থেকে সঙ্গে সঙ্গে মোছে না; মেয়াদ শেষে মোছে।

<a id="s-23-3"></a>

### 23.3 যেসব পেজ কখনো track হবে না

Website → **Privacy** → **Pages that are never tracked** → **Add page**। Exact, শুরু, অংশ বা `*` pattern দেওয়া যায়, যেমন `/patient/*`। Snippet সেখান থেকে কিছু পাঠায় না, server-ও নেয় না। Visitor browser-এ এই pattern দেখতে পারেন, তাই গোপন কিছু লিখবেন না।

**Blocked data** ঘরে বাড়তি field-এর নাম দিলে সেগুলোও মুছে ফেলা হয়।

<a id="s-23-4"></a>

### 23.4 Consent banner

একই **Privacy** tab-এ **Show TrackFlow's banner** চালু করুন। বাংলা ও ইংরেজিতে সমান দুটি button দেখায়। Visitor পরে ছোট button দিয়ে পছন্দ বদলাতে পারেন। Website-এ আগে থেকে banner থাকলে এটি বন্ধ রাখুন এবং `TrackFlow.consent()` ডাকুন ([15.6](#s-15-6))।

<a id="s-23-5"></a>

### 23.5 একজন ব্যক্তির তথ্য খোঁজা ও মোছা

**Personal data** পেজে email বা ফোন দিয়ে **Search**, তারপর **Delete all**। Event, log ও payload মুছে যায়; দৈনিক যোগফলে ব্যক্তিগত তথ্য নেই বলে সেগুলো থাকে। Audit log-এ লেখা থাকে যে মোছা হয়েছে, কিন্তু কার তা নয়।

- পুরোনো event খুঁজে পেতে একবার চালান: `php artisan trackflow:index-identities`
- প্ল্যাটফর্মে আগেই পাঠানো তথ্য এতে মোছে না। **Sent to** দেখে সেই প্ল্যাটফর্মে আলাদা অনুরোধ করুন।

<a id="s-23-6"></a>

### 23.6 সতর্কবার্তা (Alerts)

**Settings** → **Alerts** → **Send alerts**। Email address বা একটি webhook (Slack-এর মতো) দিন, সংরক্ষণ করে **Send a test** চাপুন। Worker বা scheduler থামলে, delivery বেশি ব্যর্থ হলে, token বাতিল হলে, website চুপ হয়ে গেলে বা backup না হলে জানাবে। Email-এর জন্য `.env`-এ `MAIL_*` ঠিক থাকতে হবে।

> [!NOTE]
> পুরো server বন্ধ হয়ে গেলে সে নিজে সতর্কবার্তা পাঠাতে পারে না। তাই বাইরের একটি uptime monitor দিয়ে `GET /api/v1/health` দেখুন। `.env`-এ `TRACKFLOW_HEALTH_TOKEN` দিন এবং monitor-এ header দিন `Authorization: Bearer ...`। সব ঠিক থাকলে 200, নইলে 503।

<a id="s-23-7"></a>

### 23.7 স্বয়ংক্রিয় encrypted backup

```bash
php artisan trackflow:backup --new-key   # লাইনটি .env-এ বসান
php artisan optimize && php artisan queue:restart
php artisan trackflow:backup             # প্রথম backup
```

এরপর প্রতি রাতে 02:30-এ backup হয়, নিজে যাচাই হয় এবং 14 দিন থাকে (`TRACKFLOW_BACKUP_DAYS`)। ফাইল থাকে `storage/app/private/backups`-এ।

> [!WARNING]
> `TRACKFLOW_BACKUP_KEY` ও `APP_KEY`-এর কপি **অন্য জায়গায়** রাখুন; এগুলো ছাড়া backup খোলা যায় না। Backup ফাইলও নিয়মিত অন্য কম্পিউটারে কপি করুন, কারণ disk নষ্ট হলে দুটোই যাবে।

ফেরত আনতে: `php artisan trackflow:backup --decrypt=ফাইলের-path --to=/root/restore.sql`, তারপর [18.5](#s-18-5)-এর ধাপ। Decrypt করা ফাইল কাজ শেষে মুছুন।

<a id="s-23-8"></a>

### 23.8 `trackflow:doctor` দিয়ে পরীক্ষা

```bash
php artisan trackflow:doctor --production
```

Environment, HTTPS, extension, database, migration, worker, scheduler, access, mail ও backup দেখে **PASS**, **WARN** বা **FAIL** লেখে, সঙ্গে সমাধান। এটি কিছু বদলায় না। একটিও FAIL থাকলে live করবেন না।

<a id="s-23-9"></a>

### 23.9 বাংলা dashboard

বাঁ মেনুর নিচে **বাংলা** চাপুন; আবার **English** চাপলে ফেরত। পছন্দ আপনার account-এ (login না থাকলে browser-এ) থাকে। প্ল্যাটফর্মের error ও log-এর লেখা ইংরেজিতেই থাকে, যাতে খুঁজে পাওয়া সহজ হয়।

<a id="s-23-10"></a>

### 23.10 বিজ্ঞাপনের খরচ ও ROAS

![Ad spend পেজ](docs/images/ad-spend.png)

**Ad spend** → **Add spend**, অথবা **Import CSV**। প্রথম লাইনে column-এর নাম লাগে:

```csv
date,platform,campaign,amount,currency
2026-12-20,meta,Winter offer,1250.50,BDT
2026-12-20,google_ads,,800,BDT
```

- কোনো লাইনে ভুল থাকলে কিছুই জমা হয় না। একই দিন আবার import করলে আগের পরিমাণ বদলে যায়।
- খরচ ও বিক্রির মুদ্রা আলাদা হলে **Exchange rates**-এ হার দিন। হার না থাকলে TrackFlow অনুমান করে না; কোন মুদ্রা বাদ গেছে তা দেখায়।
- এখানকার ROAS = website-এর **সব** `Purchase`-এর মূল্য ÷ খরচ। এটি প্ল্যাটফর্মের নিজের ROAS-এর সঙ্গে মিলবে না। TrackFlow প্ল্যাটফর্ম থেকে খরচ পড়ে না।

<a id="s-23-11"></a>

### 23.11 Event quality

![Event quality পেজ](docs/images/quality.png)

কোন event-এ মূল্য, মুদ্রা, পেজের URL, email বা click ID কত শতাংশে আছে এবং কী উন্নত করা দরকার, তা দেখায়। কারও তথ্য দেখায় না।

<a id="s-23-12"></a>

### 23.12 Rule-এর নতুন নিয়ন্ত্রণ

- **More URL conditions:** একাধিক শর্ত; সবগুলো মিলতে হয়।
- **Priority:** ছোট সংখ্যা আগে চলে। **Stop later rules** দিলে একই কাজে পরের rule চলে না।
- **Send to:** কোন কোন pixel-এ যাবে।
- **Preview on site:** নিজের website খুলে দেখায় কোন event যেত; আসলে কিছু পাঠায় না।

<a id="s-23-13"></a>

### 23.13 Webhook ও pixel-এর নতুন setting

Webhook-এ **Method** (POST, PUT, PATCH), **Timeout, seconds** (সর্বোচ্চ 30) ও **Payload template** দেওয়া যায়। Template একটি JSON, যেখানে `{{event.event_name}}`-এর মতো ঘর বসে।

<a id="s-23-14"></a>

### 23.14 প্রতি website-এর নিজের timezone

Website → **Settings** → **Reports** → **Use this website's timezone**। দিনের হিসাব নতুন করে হয়; যেসব দিনের মূল event মেয়াদ শেষে মুছে গেছে, সেগুলোর আগের যোগফল থাকে।

<a id="s-23-15"></a>

### 23.15 WordPress ও WooCommerce plugin

Project-এর `integrations/wordpress` folder-এ আছে:

```bash
cd integrations/wordpress && zip -r trackflow.zip trackflow
```

1. WordPress → **Plugins** → **Add New** → **Upload Plugin** দিয়ে `trackflow.zip` দিন ও activate করুন।
2. **Settings** → **TrackFlow**-এ TrackFlow-এর address, public ID ও (বিক্রি পাঠাতে) secret key দিন।
3. হাতে বসানো snippet সরান, নইলে দুবার গোনা হবে। তারপর **Check the connection**।

Order **Processing** বা **Completed** হলে server থেকে একবার `Purchase` যায়; TrackFlow সাময়িক বন্ধ থাকলে পরে আবার চেষ্টা করে। Refund পাঠানো হয় না।

<a id="s-23-16"></a>

### 23.16 Mobile app

আলাদা mobile SDK নেই। App নিজের backend-এ জানাবে, backend server API-তে পাঠাবে ([অধ্যায় 19](#ch-19))। **App-এর ভেতরে secret key রাখবেন না;** app খুলে যে কেউ তা পড়তে পারে।

<a id="s-23-17"></a>

### 23.17 Version upgrade

Repo-র `deploy/` folder-এ nginx, PHP-FPM, Supervisor, cron, logrotate, production `.env`-এর নমুনা, `deploy.sh` ও `rollback.sh` আছে। হাতে করলে ক্রম:

1. Backup নিন।
2. নতুন code, `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`।
3. `php artisan migrate --force` (শুধু যোগ করে, কিছু মোছে না)।
4. `php artisan optimize`, `php artisan queue:restart`।
5. `php artisan trackflow:index-identities` (একবার)।
6. `php artisan trackflow:doctor`।

<a id="s-23-18"></a>

### 23.18 এই server কত event নিতে পারে

Local-এ মাপা (Ryzen 5 PRO 3500U, 8 thread, 13 GB RAM; nginx, PHP-FPM 16 process, MySQL, একই কম্পিউটারে সব):

| একসঙ্গে connection | প্রতি সেকেন্ডে গৃহীত event | মাঝামাঝি সময় | 95% এর মধ্যে |
|---|---|---|---|
| 1 | 26 | 41 ms | 46 ms |
| 10 | 102 | 91 ms | 188 ms |
| 50 | 184 | 270 ms | 349 ms |

দুটি queue worker সেকেন্ডে প্রায় 54টি event প্রক্রিয়া করেছে; এতে প্ল্যাটফর্মে পাঠানোর সময় নেই। আপনার server-এ নিজে মাপুন: `npm run test:load` (শুধু `_test` database ব্যবহার করে)।
