# 📋 Research Paper Revision & Reviewer Feedback — TODO Tracking

**Target Journal:** *International Journal of Information Security (IJIS)* — **Springer Nature**  
**Manuscript Title:** *HySA-MCP: A Hybrid AI-Driven Secure Authentication Framework with Model Context Protocol (MCP) Integration*  
**Submission ID:** `c372b849-6b41-418e-ad06-5c08e86be13a`  
**Current Journal Decision:** **Major Revision (Revise and Resubmit) — Phase 2 + Red-Team & LLM-Isolation Complete (142/142 Tests Green)**  
**Last Updated:** 2026-12-01  

---

## 📊 সামগ্রিক অগ্রগতি ড্যাশবোর্ড (Overall Progress)

| বিভাগ | মোট কাজ | সম্পন্ন | চলমান | বাকি | অগ্রগতি (%) |
|---|:---:|:---:|:---:|:---:|:---:|
| **Phase 1: Reviewer Comments (1–8)** | ৮ | ৮ | ০ | ০ | **১০০%** |
| **Phase 1+2: Unit Test Suite (142/142)** | ১ | ১ | ০ | ০ | **১০০%** |
| **Phase 2: P1 Critical (`M01–M03` + Disclosures)** | ৪ | ৪ | ০ | ০ | **১০০%** |
| **Phase 2: Second Scientific Audit + Red-Team & `deterministic_hybrid`** | ২ | ২ | ০ | ০ | **১০০%** |
| **Phase 2: Live Key-Refresh Experiments (EXP-1 & EXP-2)** | ১ | ১ | ০ | ০ | **১০০%** |
| **Phase 2: P2 Important (`Fig 1–2` + `T01–T08`)** | ৩ | ২ | ১ | ০ | **৬৭%** |
| **Phase 2: P3 Editorial & Final Overleaf LaTeX** | ২ | ১ | ১ | ০ | **৫০%** |
| **সর্বমোট** | **২১** | **২০** | **১** | **০** | **৯৫%** |

---

## 🎯 রিভিউয়ারের ৮টি পয়েন্টের অগ্রগতি (Reviewer Feedback Progress)

### [x] Task 1: Validation of LLM-Driven Detection Gains (Comment 1)
- [x] **1.1** ইভালুয়েশন হারনেসে `--ai=live` অপশন ও লাইভ এপিআই ড্রাইভার প্রস্তুতকরণ (`SecurityEvaluateCommand.php`)
- [x] **1.2** গুগল জেমিনি এআই এপিআই লাইভ কানেকশন ও কোটা সক্রিয়করণ (`.env` configured, `gemini-3.1-flash-lite`)
- [x] **1.3** একাধিক সীডে (`seed=42, 7, 123, 999, 2026`) লাইভ এআই ইভালুয়েশন রান করা ও কনফিউশন ম্যাট্রিক্স সংগ্রহ (প্রকৃত পরিমাপ: Mean Recall 70.79% ± 8.77%, Accuracy 78.38% ± 6.73%, F1 0.8264 ± 0.0625, FP 0/232; eval-live-multi-20261119_100355)
- [x] **1.4** সিস্টেম প্রম্পট ও JSON-RPC ২.০ স্কিমা পেপারের সেকশন/অ্যাপেন্ডিক্সে যুক্ত করা (Appendix A তৈরি)
- [x] **1.5** সিমুলেটেড ফলাফলের পাশাপাশি লাইভ মডেলের ফলাফল টেবিল ৬-এ আপডেট করা (Table 6a ও Table 6b প্রস্তুত)
> **Status:** 🟢 *Completed (কোড, লাইভ রান ও ডকুমেন্টেশন সম্পন্ন)*

---

### [x] Task 2: Detection Gap Under Joint IP & Account Rotation (Comment 2)
- [x] **2.1** থ্রেট মডেলে লো-এন্ড-স্লো ও বিলো-থ্রেশহোল্ড অ্যাটাক বাউন্ডারি বিশ্লেষণ সম্পন্ন (`THREAT_MODEL.md` §7.2)
- [x] **2.2** পেপারের সেকশন ৪.১ এবং সেকশন ৬ এ স্পষ্টভাবে লিমিটেশন ও কমপেনসেটিং কন্ট্রোল (MFA, Subnet counter) স্বীকৃতি প্রদান
- [x] **2.3** থ্রেশহোল্ডের নিচে রোটেট করলে এআই ইনভোকেশন যে ০% তা পরিমাপ (`below_threshold_rotation` সিনারিওতে Recall 0%, AI Never Invoked 100.0%)
- [x] **2.4** পূর্বের `distributed_stuffing`-এ ৯০% রিকল হওয়ার সঠিক কারণ প্রকাশ (প্রতি অ্যাকাউন্টে ৩০টি ট্রাই $\ge 3$)
- [x] **2.5** নতুন ইউনিট টেস্ট স্যুট সংযোজন ও যাচাই (`McpBelowThresholdRotationTest.php` ৩টি টেস্ট পাস)
- [x] **2.6** স্প্রিংগার জার্নাল পেপারের Table 7 এ Attack H যোগ, Section 4.1, 5.4, 6 আপডেট এবং Paste-Ready Rebuttal Letter তৈরি
> **Status:** 🟢 *Completed (কোড, টেস্ট, মেজারমেন্ট ও ডকুমেন্টেশন সম্পূর্ণ)*

---

### [x] Task 3: Risk-Score Fusion & Challenge Consistency (Comment 3)
- [x] **3.1** কোডে $S = \max(S_{\text{rule}}, S_{\text{AI}})$ ফিউশন লজিক (F1–F5) বাস্তবায়ন ও টেস্ট পাস (`McpDecisionFusionTest.php` ৯টি টেস্ট পাস)
- [x] **3.2** মিডলওয়্যারে SUSPICIOUS হলে সরাসরি **HTTP 428 Precondition Required** রিটার্ন করে রিকোয়েস্ট থামানো নিশ্চিতকরণ (`McpChallengeEnforcementTest.php` ১১টি টেস্ট পাস)
- [x] **3.3** পেপারের **Algorithm 1 ও Algorithm 2 এর সিউডোকোড পুনর্লিখন** (কোডের বাস্তব লজিকের সাথে মিল রেখে $S \leftarrow \max(S_{rule}, S_{AI})$, $S_{AI}$ বাউন্ডিং এবং টার্মিনাল ৪২৮ চ্যালেঞ্জ এনফোর্সমেন্ট সহ প্রস্তুত)
- [x] **3.4** পেপারের সেকশন ৪.৩ ও ৪.৪-এ State-Transition Specification এবং Table 2 তে Enforced HTTP Outcome (403, 428, 429, 200) যোগ করা
- [x] **3.5** স্প্রিংগার জার্নাল রেসপন্স লেটার প্রস্তুত ও ১১৪টি টেস্টের মধ্যে ১১৪টিই পাস
> **Status:** 🟢 *Completed (কোড, টেস্ট, পেপার অ্যালগরিদম রিরাইট ও ডকুমেন্টেশন সম্পূর্ণ)*

---

### [x] Task 4: Semantics & Timing of Redis Failure Counters (Comment 4)
- [x] **4.1** প্রি-অথেনটিকেশন কাউন্টার ও সফল লগইনে ইমেইল কাউন্টার রিসেট লজিক কোডে কার্যকর (`LoginController.php`)
- [x] **4.2** কাউন্টার লাইফসাইকেল (Confirmed Failure বনাম All Requests) এর পরিষ্কার Update Sequence Table পেপারে যুক্ত করা (Section 4.1, Markdown Table)
- [x] **4.3** বৈধ ইউজারের পুনঃপুন সফল লগইনে কাউন্টার জমা না হওয়ার ডেডিকেটেড টেস্ট স্যুট তৈরি ও পাস (`McpCounterSemanticsTest.php` ৪টি টেস্ট পাস, সর্বমোট ১১৮টি পাস)
- [x] **4.4** Listing 1 ও Figure 1 এর টাইমিং অ্যানোটেশন (Read-before-attempt বনাম Write-after-failure) পেপারে সংযোজন ও Rebuttal Letter ড্রাফট তৈরি
> **Status:** 🟢 *Completed (কোড, টেস্ট, পেপার টেবিল ও ডকুমেন্টেশন সম্পূর্ণ)*

---

### [x] Task 5: Threat Detection বনাম Challenge-Based Prevention পৃথকীকরণ (Comment 5)
- [x] **5.1** মিডলওয়্যার ও ইভালুয়েশন হারনেসে pure classification decision (`X-Mcp-Decision`) এবং enforcement outcome (`X-Mcp-Enforcement`: block, challenge, allow) আলাদা করা
- [x] **5.2** মাল্টি-সীড পুলে মোট ২৩২টি বৈধ নেগেটিভ লগইন যাচাই এবং ৯৫% কনফিডেন্স ইন্টারভাল (Wilson Score ও Rule of Three: n=49 এ 0–6.1%, pooled N=232 এ 0–1.3%) পরিমাপ
- [x] **5.3** পেপারের রেজাল্ট সেকশনে Table 6a (Threat Classification) ও Table 6b (Enforcement Breakdown) আলাদা করে দেখানো
- [x] **5.4** নতুন ডেডিকেটেড টেস্ট স্যুট তৈরি (`McpDetectionVsEnforcementTest.php`, ৫টি টেস্ট পাস, মোট ১২৩টি টেস্ট পাস)
- [x] **5.5** রিভিশন পেপার ড্রাফট ও স্প্রিংগার জার্নাল রেসপন্স লেটার প্রস্তুত (`update research paper.md` Entry 05 সম্পন্ন)
> **Status:** 🟢 *Completed (কোড, হার্নেস, টেস্ট, টেবিল ৬a/৬b ও ডকুমেন্টেশন সম্পূর্ণ)*

---

### [x] Task 6: Controlled Baseline Comparison & MCP Ablation (Comment 6)
- [x] **6.1** একই ট্রাফিক ডেটাসেটে ৪টি বেসলাইন চালানোর সাপোর্ট তৈরি (`--engine=hysa|laravel_throttle|redis_only|rule_based`)
- [x] **6.2** প্রতিটি বেসলাইনের বাস্তব Recall, Precision, FPR, Latency (mean, p50, p95, p99) এবং Throughput পরিমাপ সম্পন্ন
- [x] **6.3** পেপারের Table 5-এ আনুমানিক সংখ্যার বদলে অভিন্ন ট্রেসের এই বাস্তব তুলনামূলক মেট্রিক্স প্রতিস্থাপন (`update research paper.md` Entry 06)
- [x] **6.4** মডেল কনটেক্সট প্রোটোকল (MCP) ট্রান্সপোর্ট লেয়ার অ্যাবলেশন সম্পন্ন (`driver=direct` বনাম `driver=mcp` ওভারহেড টেবিল প্রস্তুত)
- [x] **6.5** নতুন ডেডিকেটেড টেস্ট স্যুট তৈরি (`McpControlledBaselineTest.php`, ৫টি টেস্ট পাস, মোট ১২৮টি টেস্ট পাস)
> **Status:** 🟢 *Completed (কোড, টেস্ট, পেপার টেবিল ৫/৫b ও ডকুমেন্টেশন সম্পূর্ণ)*

---

### [x] Task 7: End-to-End Latency & Concurrency Benchmarking (Comment 7)
- [x] **7.1** ফাস্ট-পাথ (Redis-only ~1.4ms) বনাম স্লো-পাথ (Live Gemini ~1.9s) এর p50, p95, p99 ল্যাটেন্সি পরিমাপ করা (`php artisan security:benchmark`)
- [x] **7.2** মাল্টি-প্রসেস কনকারেন্ট টেস্ট ($C \in \{1, 10, 50, 100\}$) করে থ্রুপুট (req/s), টাইমআউট রেট এবং রিট্রাই অ্যামপ্লিফিকেশন পরিমাপ
- [x] **7.3** DoS ও রিসোর্স এক্সহশনের বিরুদ্ধে আর্কিটেকচারাল সুরক্ষা (ব্লকড আইপি এআই কলের আগেই রেডিস লেভেলে $\le 1\text{ ms}$-এ ড্রপ হওয়া) ও ৩টি মিটিগেশন (Pre-analysis CAPTCHA, Async Queue, Threat Caching) পেপারে সংযোজিত
- [x] **7.4** নতুন ডেডিকেটেড টেস্ট স্যুট তৈরি (`McpConcurrencyLatencyTest.php`, ৫টি টেস্ট পাস, মোট ১৩৩টি টেস্ট পাস)
- [x] **7.5** পেপারের Table 8, Section 5.3, Section 5.6 ও Rebuttal Letter ড্রাফট সম্পন্ন (`update research paper.md` Entry 07)
> **Status:** 🟢 *Completed (কোড, কনসোল টুলিং, টেস্ট, পেপার টেবিল ৮ ও ডকুমেন্টেশন সম্পূর্ণ)*

---

### [x] Task 8: Adversarial Manipulation of NAT-Aware Mitigation (Comment 8)
- [x] **8.1** কোডে ৩টি সফল অ্যাকাউন্টের শর্ত ও ইমেইল-স্কোপড ব্লকিং তৈরি (`McpNatMitigationTest.php`)
- [x] **8.2** আক্রমণকারী ৩টি ভ্যালিড একাউন্ট দিয়ে পয়জনিং করলে কী হবে তার সিকিউরিটি বাউন্ডারি পেপারে যোগ করা (`nat_gaming` সিনারিও, Table 9)
- [x] **8.3** ফিক্সড উইন্ডো টিটিএল (৯০০ সেকেন্ড) এবং চরম আক্রমণ অবস্থায় গ্লোবাল আইপি ব্লকিং গার্ডরেইল পেপারে স্পষ্টভাবে লেখা (`MCP_SHARED_IP_MAX_BLOCKED_ACCOUNTS = 5`, `MCP_SHARED_IP_MAX_IP_ATTEMPTS = 25`)
- [x] **8.4** নতুন টেস্ট স্যুট তৈরি (`McpNatGamingTest.php`, ৬টি টেস্ট পাস, সর্বমোট ১৩৯টি টেস্ট গ্রিন)
- [x] **8.5** পেপারের Table 9, Section 4.4, Section 6.2 ও Rebuttal Letter ড্রাফট সম্পন্ন (`update research paper.md` Entry 08)
> **Status:** 🟢 *Completed (কোড, টেস্ট, হার্নেস অ্যাটাক সিনারিও ও পেপার টেবিল ৯ সম্পূর্ণ)*

---

## 🔬 Phase 2: Revision Review Audit (সাজিদ ভাইয়ের রিপোর্ট অনুযায়ী `REVISE BEFORE RESUBMISSION`)

> **উৎস:** `sajid vai/HySA_MCP_Revision_Review_Report.pdf` ও `Table_Updation_Revised_Highlighted.pdf` (১৮-পৃষ্ঠার ম্যানুস্ক্রিপ্ট অডিট)।

### [x] Task 9 (P1 — M01): Independent Verdict Classification vs. Action Interception (Comment 5)
- [x] **9.1** `McpMaliciousLoginMiddleware.php` ও `McpSecurityService.php`-এ `X-Mcp-Model-Called`, `X-Mcp-Raw-Ai-Decision`, `X-Mcp-Parse-Status`, `X-Mcp-Fused-Decision` আলাদাভাবে এক্সপোজ করা
- [x] **9.2** `SecurityEvaluateCommand.php`-এ `independent_classification` লগ করা (১৮৬ ইভেন্ট: eligible `40` [`40/40 MALICIOUS`], early-block `75` [AI not called], sub-threshold `71`)
- [x] **9.3** শুধু eligible পপুলেশনের ওপর স্বাধীন Verdict Classification এবং Action Enforcement আলাদা করা
- [x] **9.4** নতুন ইউনিট টেস্ট যোগ ও পাস (`McpDetectionVsEnforcementTest.php`)
> **Status:** 🟢 *Completed (কোড, টেস্ট ও বাস্তব পরিমাপ সম্পন্ন)*

---

### [x] Task 10 (P1 — M02): Matched Baselines & Transport Ablation (Comment 6)
- [x] **10.1** **অভিন্ন ১৮৬-ইভেন্ট ট্রেস (`seed=42`)**-এ `laravel_throttle` (`16.79%`, 0.17ms), `redis_only` (`83.94%`, 0.35ms), `rule_based` (`21.17%`), `HySA direct` (`83.94%`, 1.07ms p50) এবং `HySA mcp` (`83.94%`, 1.27ms p50) রান সম্পন্ন
- [x] **10.2** প্রতিটি ইঞ্জিনের matched latency (`mean`, `p50`, `p95`, `p99`) ও throughput সংগ্রহ
- [x] **10.3** Direct vs. MCP JSON-RPC 2.0 ablation একই ট্রেসে রান: উভয়ক্ষেত্রে **83.94%** রিকল, MCP ওভারহেড **+0.43 ms mean (+0.04 ms p50)** — ⚠️ সংশোধিত 2026-11-28 (Phase 2 Addendum-এর চূড়ান্ত event-weighted মান; পুরনো +0.29/+0.20 বাতিল; Entry 10 দেখুন)
> **Status:** 🟢 *Completed (matched 186-event runs সম্পন্ন)*

---

### [x] Task 11 (P1 — M03): NAT Post-Quarantine Collateral Availability (Comment 8)
- [x] **11.1** `SecurityEvaluateCommand.php`-এ `nat_post_quarantine` (৪৩ ইভেন্ট) ও `--circuit-breaker=on|off` সাপোর্ট যোগ
- [x] **11.2** ⚠️ সংশোধিত 2026-11-28 (Phase 2 Addendum-অনুযায়ী): `nat_enterprise_expiry`-তে CB ON **৫** AI কল বনাম OFF **১৪** (64.29% সাশ্রয়); quarantine-চলাকালীন legit denial **5/13 (38.46%)**, TTL expiry-র পরে **100% recovery (5/5)** — পুরনো "১০/১০ ব্লকড" ভাষা বাতিল; পেপারে Entry 10.2-র প্রতিস্থাপন-টেক্সট ব্যবহার করুন
- [x] **11.3** `McpNatGamingTest.php`-এ `test_post_quarantine_collateral_occurs_only_after_breaker_trips` টেস্ট যোগ ও পাস (`141/141` টেস্ট সবুজ)
> **Status:** 🟢 *Completed (কোড, টেস্ট ও পরিমাপ সম্পন্ন)*

---

### [x] Task 12 (P1/P2): Schema, Telemetry & Benchmark Sample Disclosures (Audit p. 8)
- [x] **12.1** `AnalyzeLoginRiskTool::inputSchema()`, `SecurityPrompt` (`SAFE/MALICIOUS` vs `SUSPICIOUS` parser), `McpMaliciousLoginMiddleware:184` (`HTTP 429` challenge issuance limit) যাচাই ও ডকুমেন্টেড
- [x] **12.2** M01/M02/M03 ও Table 8 ডিসক্লোজার (`C=100` vs `30`, `Path B` 5 requests) `update research paper.md`-এ সংযুক্ত
> **Status:** 🟢 *Completed*

---

### [ ] Task 13 (P2 — T01–T08): Textual & Consistency Corrections
- [ ] **13.1** **T01 (Abstract):** `70.79%` vs `70.80%` vs pooled `70.84%` rounding কনভেনশন ঠিক করা ও latency `1.14–2.16 ms` স্পষ্ট করা
- [ ] **13.2** **T02 (§4.3 & Table 3):** শেষের পুনরাবৃত্তি বাক্য মুছা; `F1/F2 > F3–F5b` precedence উল্লেখ; Table 3-এ `428` conditional ও challenge issuance limit শেষ হলে **HTTP 429** (`McpMaliciousLoginMiddleware.php:184`) স্পষ্ট করা
- [ ] **13.3** **T03–T07:** `off`-মোডে `89` যে "escalation opportunities" (০টি LLM কল), `distributed_stuffing`-এ `54` intercepted vs `27` AI calls স্পষ্ট করা, এবং ওভারক্লেইম কমানো
- [ ] **13.4** **T08:** `"Appendix Appendix A/B/C"` ডুপ্লিকেট প্রিফিক্স ঠিক, `"temperature 0 (not a determinism guarantee)"` লেখা, এবং MCP transport বনাম OpenAI-compatible upstream endpoint আলাদা করা
> **Status:** 🟡 *Pending (P2 Important — ইউজারের নির্দেশনার অপেক্ষায়)*

---

### [x] Task 14 (P2): Figure 1 & Figure 2 Replacement (`fig1.mmd`, `fig2.mmd` & PNG)
- [x] **14.1** **Figure 1 (System Architecture):** `F1–F5b`-কে Fusion Engine-এ স্থানান্তর, NAT-aware scope + circuit breaker, `428 terminal` ও middleware read vs post-credential write আলাদা করে `fig1.mmd` ও PNG রেন্ডার সম্পন্ন
- [x] **14.2** **Figure 2 (Verification Workflow):** একক রিকোয়েস্টের ভেতরে failure-to-gate লুপ বাদ দিয়ে degraded branch (`high→403`, `medium→strike 429→900s block`), `428 terminal` (limit `429`), ও `guarded reset` সহ `fig2.mmd` ও PNG রেন্ডার সম্পন্ন
> **Status:** 🟢 *Completed*

---

### [ ] Task 15 (P3): Editorial, LaTeX Layout & Final Submission Package
- [ ] **15.1** সতর্কতা: পুরনো `main_springer(1).tex` (MiniMax, 106/106) ব্যবহার না করে বর্তমান ১৮-পৃষ্ঠার revised LaTeX সোর্সে এডিট করা
- [ ] **15.2** Table 1 প্রস্থ, Listing 1 (LUA delimiter সহ একসাথে রাখা), Page 11-এর ৬টি টেবিল আলাদা পাতায় ভাগ, Table 18/21 ফরম্যাটিং ঠিক করা
- [ ] **15.3** Clean & Marked-up PDF এবং Point-by-Point Rebuttal Letter ফাইনাল পেজ/টেবিল/ফিগার নম্বর সহ আপডেট করা

---

### [x] Task 16 (Second Scientific Audit): Consistency, Live Throughput & 3-Topology NAT Fixes
- [x] **16.1** `rule_based` (`ai_enabled=false`) কৃত্রিম 200ms retry sleep সরিয়ে আসল **1.28 ms** (`780.7 req/s`) পরিমাপ (`McpSecurityService.php`, `SecurityEvaluateCommand.php`)
- [x] **16.2** `buildReport()` থ্রুপুট বাগ (`222.3 req/s` → **`0.6 req/s`**) ফিক্স করে $Q = N / T_{\text{elapsed}}$ ও event-weighted pooled latency গণনা + matched 186-event Live Gemini (`eval-live-20261128_155425.json`) ও `Raw vs. Fused` টেবিল যুক্ত করা
- [x] **16.3** ৩-টপোলজি NAT (`nat_residential`, `nat_enterprise_expiry` **100% post-expiry recovery**, `nat_proxy`) এবং `legit_anomalous` (model-level FPR) রান ও ডকুমেন্টেড
- [x] **16.4** `update research paper.md`-এ NAT AI-call savings **73.68%**, `>= 25` থ্রেশহোল্ড, `SADD_WITH_TTL_LUA` fixed-window set-level TTL, `59+6+6=71`, 5-সিড `eval-live-multi-20261119_100355.json`-এর আসল ক্যাটাগরি ব্রেকডাউন, Rule-of-Three vs Wilson CI ও **`141 passed (649 assertions)`** আপডেট করা
> **Status:** 🟢 *Completed (কোড, এক্সপেরিমেন্ট ও `update research paper.md` সম্পূর্ণ)*

---

### [ ] Task 17 (External Final-Audit Compliance — Entry 11, 2026-11-28 সন্ধ্যা)
- [x] **17.1** অডিটের ৯টি পাঠ-সংশোধনী প্রয়োগ (Table 6a প্রতিস্থাপন, 54≠27, F4/degraded বিভাজন, strike-semantics, temperature-ভাষা, 226/5.4× অবশিষ্টাংশ, NAT-দাবি ৮ স্থানে) — `update research paper.md` Entry 11.1
- [x] **17.2** নতুন লাইভ এক্সপেরিমেন্ট চালানো (EXP-1 MCP-driver, EXP-2 legit_anomalous) — **root cause: Gemini API-টোকেন দিন-মাঝে expire** (curl-প্রমাণ: "invalid API key"); EXP-1 তবুও degraded-মোডের matched-trace লাইভ-প্রমাণ (21.17%, FP 0, 49/49 legit)
- [x] **17.3a** ✅ EXP-2 সম্পূর্ণ ও স্বাধীন-যাচাইকৃত (Entry 11.6: model-FPR 0/9, hard-block 0, rule-floor friction 9/40 recoverable)
- [ ] **17.3** ⬜ **ইউজার-অ্যাকশন:** `.env`-এর নতুন **`GEMINI_API_KEY`** স্লটে valid `AIza…` কী বসান (কোড এখন GEMINI_API_KEY→LLM_API_KEY→MINIMAX_API_KEY অগ্রাধিকারে পড়ে) → Entry 11.3-এর ২টি কমান্ড পুনঃরান → ফল Entry 11-এ যোগ
- [ ] **17.4** ⬜ D2 ওভারলিফ-কম্পাইল (Entry 01–11 + T01–T08 + P3)

### [x] Task 17 (Live Key-Refresh Closure): EXP-1 (`--driver=mcp`) & EXP-2 (`legit_anomalous`)
- [x] **17.1** EXP-1 Live Gemini via MCP JSON-RPC 2.0 (`eval-live-20261128_163809.json`): `58.39%` recall (80/137), `0%` FPR (49/49), `87` eligible calls, `1,218.96 ms` mean, `0.8 req/s`
- [x] **17.2** EXP-2 Live Gemini `legit_anomalous` (`eval-live-20261128_163405.json`): **`0.00%` model-level FPR (`9/9 SAFE`)**, `0` hard blocks (`403`), `9` recoverable `428` CAPTCHA
- [x] **17.3** `.env` প্লেসহোল্ডারে স্যানিটাইজড (`GEMINI_API_KEY=your_gemini_api_key_here`), Entry 11.6 যোগ ও অডিট চেকলিস্ট **১৭/১৭ সম্পূর্ণ**
> **Status:** 🟢 *Completed*

---

### [x] Task 18 (Dec 1 Closure): MCC, Redis Memory, `deterministic_hybrid` & Red-Team Framing
- [x] **18.1** **MCC (`0.6233`) & 2,000-sample Bootstrap 95% CIs** (`[0.5858, 0.6621]`), **Empirical Redis 7 Memory (`2,059.39 KB` / `2.011 MB` across 17,000 keys)**, ও MCP Threat Analysis (`Entry 12.6`)
- [x] **18.2** **Controlled LLM Isolation (`--engine=deterministic_hybrid`):** `79.56%` (`0` 403s, `90` 428s) vs. Full HySA-MCP (`65–115` 403s, `74.4%` challenge reduction); `McpControlledBaselineTest` আপডেট → **`142 passed (653 assertions)`** (`Entry 12.7`)
- [x] **18.3** **Red-Team Pre-Emptive Framing** (`Entry 12.8`) ও তিনটি ফাইনাল PDF (`1. Rebuttal`, `2. Marked-up`, `3. Clean`) ও `manuscript change list.md` রিজেনারেট ও যাচাইকৃত
> **Status:** 🟢 *Completed*

---

### [x] Task 18 (শেষ ৩ Audit সংশোধনী — Entry 12, 2026-11-28 রাত)
- [x] **18.1** Degraded-Mode Spec Sync — Algorithm 1 Step 5 ↔ কোড ↔ ফিগার একই semantics-এ (429+block tripping; 1–N-1 monitored)
- [x] **18.2** 429 Attribution — `X-Mcp-429-Reason` টেলিমেট্রি + হার্নেস `throttle_429` ব্রেকডাউন; ডকুমেন্টে দ্বৈত-উৎস স্পষ্ট; **আগের "7 429=degraded" ভুল ছিল — আসলে challenge-limit** (verified)
- [x] **18.3** CI Standardization — Wilson primary + Ro3 secondary, সর্বত্র সামঞ্জস্যপূর্ণ
- [x] 141/141 টেস্ট সবুজ

## 📝 এডিটর নির্দেশিকা ও পেপার ডেলিভারেবলস (Deliverables)

- [x] **D1 (Initial Package):** প্রাথমিক Marked-Up PDF, Clean PDF, LaTeX Zip ও Rebuttal Letter (`glm/problem solve/`) তৈরি করা হয়েছে — ⚠️ **SUPERSEDED (2026-11-28):** এই প্যাকেজের `main.tex` (৯৮-লাইন স্কেলেটন) ও PDF-গুলোতে পুরনো সংখ্যা (11.11%/259-event) — **D2 না হওয়া পর্যন্ত কোনো D1-ফাইল জমা/শেয়ার নিষেধ** (Entry 10.4)
- [ ] **D2 (Phase 2 Final Package):** Overleaf-এ Task 13 ও Task 15 বসিয়ে চূড়ান্ত Clean/Marked-Up PDF ও Rebuttal Letter কম্পাইল করা

---

## 📌 পরবর্তী তাৎক্ষণিক পদক্ষেপ (Next Action Item):
👉 **Overleaf / LaTeX ইন্টিগ্রেশন (Task 13 & Task 15):** সাজিদ ভাইকে `update research paper.md`-র **Entry 10** (ফাইনাল reconciliation-টেক্সট: ভ্যারিয়েন্স-reconcile, 0%-collateral সংশোধন, AI-buys-প্যারা, রেসপন্স-সংযোজন) + নতুন `Fig:1`/`Fig:2` PNG + JSON আর্টিফ্যাক্ট দিয়ে বর্তমান ১৮-পৃষ্ঠার revised `.tex`-এ বসিয়ে চূড়ান্ত PDF কম্পাইল করা।
