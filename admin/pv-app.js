/* PetVerse Admin: phone app (home screen + notifications), couriers (Steadfast + Pathao), price & stock editor */
"use strict";
SETTINGS.splice(SETTINGS.findIndex(s => s[0] === "pixel"), 0, ["notify", "Phone Alerts", "bell"]);
{ const c = SETTINGS.find(s => s[0] === "courier"); if (c) c[1] = "Courier"; }

/* ---------- couriers ---------- */
async function cTest(by, b) { b.disabled = true; const j = await api("courier_test", { by }); b.disabled = false; toast(j.error || j.msg) }
function pickCourier(no) {
  modal(`<div class="mh"><h3>Send ${esc(no)} to courier · কুরিয়ারে পাঠান</h3><button class="ic" onclick="closeModal()">✕</button></div><div class="mb"><div class="cpick">
   <button onclick="sendCourier('${esc(no)}',this,'steadfast')"><i style="background:#13a26b">SF</i><span>Steadfast<small>Name, phone, address and COD go automatically</small></span></button>
   <button onclick="sendCourier('${esc(no)}',this,'pathao')"><i style="background:#e8262d">P</i><span>Pathao<small>48-hour delivery, weight 0.5 kg (change in Pathao if needed)</small></span></button>
  </div><p class="mu sm" style="margin:12px 0 0">Keys not added yet? Settings → Courier · সেটিং → কুরিয়ার</p></div>`);
}
sendCourier = async function (no, b, by = "steadfast") {
  if (b) b.disabled = true; const j = await api("courier_send", { no, by }); if (b) b.disabled = false;
  if (j.error) return toast(j.error);
  toast((by === "pathao" ? "Sent to Pathao ✓ " : "Sent to Steadfast ✓ ") + "Tracking: " + (j.courier.tracking_code || j.courier.code || ""));
  closeModal(); await load("orders", true); route();
};

/* ---------- price & stock on one page ---------- */
Inventory = async function (V, filter) {
  title("Price & Stock"); await load("products", true); let f = filter || "", q = ""; const ch = {};
  const all = allProducts(), n = c => all.filter(c).length, low = x => x.st !== undefined && x.st !== "" && x.st < 10;
  V.innerHTML = head("Price & Stock", "এক পেজেই সব প্রোডাক্টের দাম আর স্টক বদলান। বদলানো ঘর বেগুনি হবে, তারপর নিচে Save চাপুন।", `<input id="psq" placeholder="Search product · খুঁজুন"><button class="btn" onclick="mktPrice(this)">🔄 Market price · বাজার দাম</button>`) +
    `<div class="tabs" id="itabs" style="margin-bottom:14px"><button data-f="">All<small>${all.length}</small></button><button data-f="noprice">No price<small>${n(x => !x.p)}</small></button><button data-f="low">Low stock<small>${n(low)}</small></button><button data-f="out">Out of stock<small>${n(x => x.st === 0)}</small></button></div>
    <div class="card"><div class="tw"><table class="tbl pse"><thead><tr><th>Photo</th><th>Product</th><th>Category</th><th>Price ৳</th><th>Old price ৳ <i class="mu">(cut)</i></th><th>Stock <i class="mu">(empty = no limit)</i></th></tr></thead><tbody id="ilist"></tbody></table></div></div>
    <div class="pse-bar" id="psb" hidden><span id="psn"></span><span><button class="btn w s" onclick="route()">Cancel</button> <button class="btn gr" onclick="psSave(this)">${ic("check")} Save all</button></span></div>`;
  const draw = () => {
    const L = all.filter(x => (!q || (x.n + " " + (x.b || "")).toLowerCase().includes(q)) && (!f || (f === "noprice" ? !x.p : f === "low" ? low(x) : f === "out" ? x.st === 0 : true)));
    $("#ilist").innerHTML = L.length ? L.slice(0, 400).map(x => `<tr><td class="ph1">${thumb(x) || ""}</td><td class="nm"><b>${esc(x.n)}</b><br><span class="mu sm">${esc(x.b || "")}</span></td><td class="ct"><span class="tag">${esc(catName(x._k))}</span></td>
      <td data-l="Price ৳"><input type="number" min="0" data-id="${esc(x.id)}" data-k="p" value="${ch[x.id]?.p ?? (x.p || "")}"></td><td data-l="Old price ৳"><input type="number" min="0" data-id="${esc(x.id)}" data-k="o" value="${ch[x.id]?.o ?? (x.o || "")}"></td><td data-l="Stock"><input type="number" min="0" data-id="${esc(x.id)}" data-k="st" value="${ch[x.id]?.st ?? (x.st ?? "")}"></td></tr>`).join("") : `<tr><td colspan="6" class="empty">No products</td></tr>`;
    $$("#ilist input").forEach(i => { if (ch[i.dataset.id] && i.dataset.k in ch[i.dataset.id]) i.classList.add("ch"); i.oninput = () => { (ch[i.dataset.id] = ch[i.dataset.id] || {})[i.dataset.k] = i.value; i.classList.add("ch"); const c = Object.keys(ch).length; $("#psb").hidden = !c; $("#psn").textContent = c + " product(s) changed · " + c + "টি প্রোডাক্ট বদলেছে" } });
    $$("#itabs button").forEach(b => b.classList.toggle("on", b.dataset.f === f));
  };
  $$("#itabs button").forEach(b => b.onclick = () => { f = b.dataset.f; draw() });
  $("#psq").oninput = e => { q = e.target.value.trim().toLowerCase(); draw() };
  window.psSave = async b => {
    for (const id in ch) { const P = findProd(id); if (!P) continue; const c = ch[id];
      if ("p" in c) { const v = +c.p || 0; if (v) P.x.p = v; else delete P.x.p }
      if ("o" in c) { const v = +c.o || 0; if (v) P.x.o = v; else delete P.x.o }
      if ("st" in c) { if (c.st === "") delete P.x.st; else P.x.st = Math.max(0, +c.st) } }
    b.disabled = true; if (await save("products")) { toast("Saved ✓ দাম ও স্টক আপডেট হয়েছে"); bell(); route() } else b.disabled = false;
  };
  draw();
};

/* ---------- phone app: home screen + push notifications ---------- */
const b64ToU8 = s => { s = s.replace(/-/g, "+").replace(/_/g, "/"); s += "===".slice((s.length + 3) % 4); const r = atob(s); return Uint8Array.from(r, c => c.charCodeAt(0)) };
if ("serviceWorker" in navigator && !DEMO_URL() && !/PetVerseAdminApp/.test(navigator.userAgent)) navigator.serviceWorker.register("sw.js").catch(() => { });
function DEMO_URL() { return location.protocol === "file:" }
async function pushOn(b) {
  if (typeof DEMO !== "undefined" && DEMO) return toast("Demo: notifications work on the real site");
  if (!("serviceWorker" in navigator) || !("PushManager" in window)) return toast("এই ব্রাউজারে হবে না। ফোনের Chrome এ admin খুলে Add to Home screen করুন। iPhone: Safari → Share → Add to Home Screen, তারপর সেখান থেকে খুলুন।");
  if (b) b.disabled = true;
  try {
    const perm = await Notification.requestPermission(); if (perm !== "granted") { if (b) b.disabled = false; return toast("Notification Allow করা হয়নি। ব্রাউজার সেটিং থেকে Allow দিন।") }
    const reg = await navigator.serviceWorker.ready; const k = await api("push_key");
    if (!k.key) throw new Error(k.error || "no key");
    let sub = await reg.pushManager.getSubscription();
    if (!sub) sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: b64ToU8(k.key) });
    const j = await api("push_sub", { sub: sub.toJSON() }); if (j.error) throw new Error(j.error);
    try { localStorage.setItem("pv_push", "1") } catch (e) { }
    toast("চালু হয়েছে ✓ নতুন অর্ডার এলে ফোনে নোটিফিকেশন আসবে"); api("push_test", {});
    $$(".appcard").forEach(x => x.remove());
  } catch (e) { toast("Could not turn on: " + e.message) }
  if (b) b.disabled = false;
}
let _inst = null; addEventListener("beforeinstallprompt", e => { e.preventDefault(); _inst = e; $$(".appcard .inst").forEach(x => x.hidden = false) });
async function appInstall() { if (_inst) { _inst.prompt(); _inst = null } else toast("Chrome ⋮ menu → Add to Home screen / Install app") }
function appCard() {
  if (INAPP()) return "";
  let on = false; try { on = localStorage.getItem("pv_push") === "1" && Notification.permission === "granted" } catch (e) { }
  if (on || (typeof DEMO !== "undefined" && DEMO) || !can("orders")) return "";
  const standalone = matchMedia("(display-mode: standalone)").matches || navigator.standalone;
  return `<div class="appcard"><div><b>📲 নতুন অর্ডার ফোনে নোটিফিকেশনে পান</b><p>${standalone ? "নিচের বোতাম চাপুন → Allow।" : "প্রথমে Admin টা হোম স্ক্রিনে নিন (Install), তারপর নোটিফিকেশন চালু করুন।"} নোটিফিকেশন চাপলেই প্রোডাক্টের ছবি সহ অর্ডার দেখবেন।</p></div><div style="display:flex;gap:8px;flex-wrap:wrap">${standalone ? "" : `<button class="btn w s inst" onclick="appInstall()">⬇ Install app</button>`}<button class="btn s" onclick="pushOn(this)">🔔 Turn on</button></div></div>`;
}
{ const _r = route; route = async function () { await _r(); const p = (location.hash.slice(1) || "dashboard").split("/")[0]; if (p === "dashboard" || p === "orders") { const c = appCard(); if (c && !$(".appcard")) { const V = $("#view"), t = V.querySelector(".ph"); (t || V.firstChild) ? (t || V.firstElementChild).insertAdjacentHTML("afterend", c) : V.insertAdjacentHTML("afterbegin", c) } } } }

/* ---------- Android admin app (PetVerse Admin APK): native order alerts ---------- */
const INAPP = () => !!(window.PVApp && /PetVerseAdminApp/.test(navigator.userAgent));
async function appLink() { if (!INAPP() || !ME || !can("orders")) return; try { if (PVApp.hasKey()) return; const j = await api("app_key", {}); if (j.key) { PVApp.setKey(j.key); toast("✓ এই ফোনে নতুন অর্ডারের নোটিফিকেশন চালু") } } catch (e) { } }
{ const _lo = logout; logout = async function () { try { if (INAPP()) PVApp.clearKey() } catch (e) { } return _lo() } }
{ const _r2 = route; route = async function () { await _r2(); appLink() } }
/* new orders while the app is open: refresh the list + badge every minute */
setInterval(async () => { if (document.hidden || (typeof DEMO !== "undefined" && DEMO) || !ME || !can("orders")) return; const before = (DB.orders || []).length; await load("orders", true); if ((DB.orders || []).length > before) { drawNav(); if ((location.hash.slice(1) || "dashboard").startsWith("orders") && !$("#modal").hidden === false) route(); toast("🛒 নতুন অর্ডার এসেছে!") } }, 60000);

/* ---------- market price check: compare our prices with today's prices of the shop our photos came from ---------- */
async function mktPrice(b) {
  if (typeof DEMO !== "undefined" && DEMO) return toast("Demo: works on the real site");
  b.disabled = true; const t = b.textContent; b.textContent = "Checking… 30 sec"; const j = await api("price_sync", {}); b.disabled = false; b.textContent = t;
  if (j.error) return toast(j.error);
  const L = (j.items || []).filter(x => x.new !== x.old || x.cmp);
  modal(`<div class="mh"><h3>Market prices · বাজারের দাম</h3><button class="ic" onclick="closeModal()">✕</button></div><div class="mb"><p class="mu" style="margin:0 0 10px">${j.items.length} products matched. ${L.length} have a different price. টিক দেওয়া গুলো Apply চাপলে বদলাবে। সাইজ/ওজন মিলিয়ে দেখে নিন।</p>
   ${L.length ? `<div class="tw"><table class="tbl mkt"><thead><tr><th><input type="checkbox" checked onchange="$$('.mk').forEach(c=>c.checked=this.checked)"></th><th>Product</th><th>Now</th><th>Market</th><th>Size / pack</th></tr></thead><tbody>${L.map((x, i) => `<tr><td><input type="checkbox" class="mk" data-i="${i}" checked></td><td><b>${esc(x.n)}</b><br><span class="mu sm">${esc(x.title)}</span>${x.stock ? "" : ' <span class="tag r">out of stock there</span>'}</td><td>${x.old ? tk(x.old) : "—"}</td><td><b>${tk(x.new)}</b>${x.cmp ? `<br><s class="mu sm">${tk(x.cmp)}</s>` : ""}</td><td class="sm">${esc(x.var || "—")}${x.vars ? `<br><span class="mu">${esc(x.vars)}</span>` : ""}</td></tr>`).join("")}</tbody></table></div>` : '<div class="empty">All prices already match ✓</div>'}
  </div><div class="mf"><span style="flex:1"></span><button class="btn w" onclick="closeModal()">Close</button>${L.length ? `<button class="btn gr" id="mkGo">${ic("check")} Apply selected</button>` : ""}</div>`, true);
  const go = $("#mkGo"); if (go) go.onclick = async () => {
    let n = 0; $$(".mk").forEach(c => { if (!c.checked) return; const x = L[+c.dataset.i], P = findProd(x.id); if (!P) return; P.x.p = x.new; if (x.cmp) P.x.o = x.cmp; else delete P.x.o; n++ });
    go.disabled = true; if (await save("products")) { toast(n + " prices updated ✓"); closeModal(); route() } else go.disabled = false;
  };
}

/* ---------- keep every product photo on this server (so a photo never disappears if another website removes it) ---------- */
async function savePhotos(b) {
  if (typeof DEMO !== "undefined" && DEMO) return toast("Demo: works on the real site");
  await load("products", true); const U = new Set();
  for (const k in (DB.products || {})) for (const x of (DB.products[k] || [])) for (const u of [x.r, x.i, ...(Array.isArray(x.ph) ? x.ph : [x.ph]), ...(x.g || [])]) if (typeof u === "string" && /^https:\/\//.test(u) && !/unsplash|wa\.me/.test(u)) U.add(u);
  const L = [...U]; let ok = 0, n = 0; b.disabled = true;
  for (const u of L) { for (const w of [480, 800]) { try { const r = await fetch("../img.php?w=" + w + "&u=" + encodeURIComponent(u), { cache: "no-store" }); if (r.ok && /image/.test(r.headers.get("content-type") || "")) ok++ } catch (e) { } }
    n++; b.textContent = "Saving… " + n + " / " + L.length }
  b.disabled = false; b.textContent = "✓ Done: " + n + " photos saved on your server";
  toast("✓ " + n + "টা ছবি আপনার সার্ভারে সেভ হয়েছে");
}
{ const _bk = Backup; Backup = function (V) { const r = _bk(V); if (ME && ME.role === "super") V.insertAdjacentHTML("beforeend", `<div class="card" style="margin-top:16px"><div class="card-b"><h3 style="margin:0 0 6px">Save all product photos to your server <small class="bn">সব ছবি নিজের সার্ভারে রাখুন</small></h3><p class="mu" style="margin:0 0 12px">Many product photos come from other shop websites. Press once: every photo is copied to your own hosting, so the shop keeps working even if those websites change. ছবিগুলো আপনার হোস্টিং এ কপি হয়ে থাকবে, অন্য সাইট ছবি সরালেও আপনার দোকানে ছবি থাকবে। ৫-১০ মিনিট লাগতে পারে, পেজ বন্ধ করবেন না।</p><button class="btn" onclick="savePhotos(this)">Save all photos now</button></div></div>`); return r } }
