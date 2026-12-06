/* Dropline Website Builder editor */
(function () {
  "use strict";
  var init = JSON.parse(document.getElementById("init").textContent);
  var S = init.site;
  var siteId = init.id;
  var slug = init.slug;
  var status = init.status;
  var csrf = document.querySelector('meta[name="csrf"]').content;
  var panel = document.getElementById("panel");
  var frame = document.getElementById("preview");
  var saveState = document.getElementById("saveState");
  var dirty = false, saving = false, previewTimer = null, saveTimer = null;

  var LABELS = { hero: "Top banner", about: "About", services: "Services / features", gallery: "Photo gallery", cta: "Call to action", text: "Text block", contact: "Contact details" };
  var FIELDS = {
    hero: [["heading", "Headline", "text", 120], ["text", "Intro text", "area", 2000], ["button_text", "Button text", "text", 40], ["button_link", "Button link", "link", 300], ["image", "Photo (optional)", "image"]],
    about: [["heading", "Heading", "text", 120], ["text", "Text", "area", 2000], ["image", "Photo (optional)", "image"]],
    services: [["heading", "Heading", "text", 120], ["items", "Items", "items"]],
    gallery: [["heading", "Heading", "text", 120], ["images", "Photos", "images"]],
    cta: [["heading", "Heading", "text", 120], ["text", "Text", "area", 2000], ["button_text", "Button text", "text", 40], ["button_link", "Button link", "link", 300]],
    text: [["heading", "Heading", "text", 120], ["text", "Text", "area", 2000]],
    contact: [["heading", "Heading", "text", 120], ["text", "Intro text (optional)", "area", 2000], ["email", "Email", "email", 190], ["phone", "Phone", "text", 40], ["address", "Address", "area", 200]]
  };

  /* ---------- tiny DOM helper ---------- */
  function el(tag, props, kids) {
    var n = document.createElement(tag);
    if (props) Object.keys(props).forEach(function (k) {
      var v = props[k];
      if (k === "class") n.className = v;
      else if (k === "text") n.textContent = v;
      else if (k.slice(0, 2) === "on") n.addEventListener(k.slice(2), v);
      else if (v === true) n.setAttribute(k, "");
      else if (v !== false && v != null) n.setAttribute(k, v);
    });
    (kids || []).forEach(function (c) { if (c) n.appendChild(typeof c === "string" ? document.createTextNode(c) : c); });
    return n;
  }

  /* ---------- server calls ---------- */
  function api(action, body, raw) {
    var opts = { method: "POST", headers: { "X-CSRF-Token": csrf }, credentials: "same-origin" };
    if (body instanceof FormData) opts.body = body;
    else { opts.headers["Content-Type"] = "application/json"; opts.body = JSON.stringify(body || {}); }
    return fetch("/account/api.php?action=" + action + "&site=" + siteId, opts).then(function (r) {
      if (raw) { if (!r.ok) throw new Error("Preview failed"); return r.text(); }
      return r.json().catch(function () { return { error: "Unexpected server response." }; }).then(function (d) {
        if (!r.ok || d.error) throw new Error(d.error || "Something went wrong.");
        return d;
      });
    });
  }
  function toast(msg, isErr, link) {
    var t = document.getElementById("toast");
    t.textContent = msg;
    if (link) { t.appendChild(document.createTextNode(" ")); t.appendChild(el("a", { href: link, target: "_blank", rel: "noopener", text: "Open it" })); }
    t.className = "toast" + (isErr ? " err" : "");
    t.hidden = false;
    clearTimeout(toast._t);
    toast._t = setTimeout(function () { t.hidden = true; }, 6000);
  }

  /* ---------- preview + autosave ---------- */
  function refreshPreview() {
    var y = 0;
    try { y = frame.contentWindow.scrollY || 0; } catch (e) {}
    api("preview", { site: S }, true).then(function (html) {
      frame.onload = function () { try { frame.contentWindow.scrollTo(0, y); } catch (e) {} };
      frame.srcdoc = html;
    }).catch(function () { setState("Preview unavailable, check your connection", true); });
  }
  function setState(txt, err) { saveState.textContent = txt; saveState.className = err ? "err" : ""; }
  function changed(structural) {
    dirty = true;
    setState("Unsaved changes…");
    clearTimeout(previewTimer); previewTimer = setTimeout(refreshPreview, structural ? 50 : 450);
    clearTimeout(saveTimer); saveTimer = setTimeout(save, 1500);
    if (structural) renderPanel();
  }
  function save() {
    if (saving) { clearTimeout(saveTimer); saveTimer = setTimeout(save, 800); return Promise.resolve(); }
    if (!dirty) return Promise.resolve();
    saving = true; dirty = false; setState("Saving…");
    return api("save", { site: S }).then(function (d) {
      saving = false; setState("All changes saved at " + d.saved_at);
    }).catch(function (e) {
      saving = false; dirty = true; setState("Not saved: " + e.message, true);
      throw e;
    });
  }
  window.addEventListener("beforeunload", function (e) { if (dirty || saving) { e.preventDefault(); e.returnValue = ""; } });

  /* ---------- publish ---------- */
  var publishBtn = document.getElementById("publishBtn");
  var unpublishBtn = document.getElementById("unpublishBtn");
  var viewLive = document.getElementById("viewLive");
  function syncPublishUi() {
    var live = status === "published";
    publishBtn.textContent = live ? "Publish changes" : "Publish";
    unpublishBtn.hidden = !live; viewLive.hidden = !live;
    viewLive.href = "/s/" + encodeURIComponent(slug);
  }
  publishBtn.addEventListener("click", function () {
    publishBtn.disabled = true;
    clearTimeout(saveTimer);
    dirty = true;
    save().then(function () { return api("publish", { site: S }); }).then(function (d) {
      status = "published"; syncPublishUi(); toast(d.message + " dropline.us" + d.url, false, d.url);
    }).catch(function (e) { toast(e.message, true); }).then(function () { publishBtn.disabled = false; });
  });
  unpublishBtn.addEventListener("click", function () {
    unpublishBtn.disabled = true;
    api("unpublish").then(function (d) { status = "draft"; syncPublishUi(); toast(d.message); })
      .catch(function (e) { toast(e.message, true); }).then(function () { unpublishBtn.disabled = false; });
  });

  /* ---------- device size ---------- */
  document.querySelectorAll(".devices button").forEach(function (b) {
    b.addEventListener("click", function () {
      document.querySelectorAll(".devices button").forEach(function (x) { x.setAttribute("aria-pressed", x === b ? "true" : "false"); });
      document.getElementById("frameBox").style.maxWidth = b.dataset.w;
    });
  });

  /* ---------- uploads ---------- */
  function pickImage(done) {
    var inp = el("input", { type: "file", accept: "image/jpeg,image/png,image/webp,image/gif" });
    inp.addEventListener("change", function () {
      var f = inp.files[0];
      if (!f) return;
      if (f.size > init.maxUploadMb * 1048576) { toast("Photos must be " + init.maxUploadMb + " MB or smaller.", true); return; }
      var fd = new FormData(); fd.append("image", f);
      setState("Uploading photo…");
      api("upload", fd).then(function (d) { done(d.url); }).catch(function (e) { toast(e.message, true); setState("Upload failed", true); });
    });
    inp.click();
  }

  /* ---------- field editors ---------- */
  function field(label, input, hint) {
    return el("label", { class: "fld" }, [el("span", { text: label }), input, hint ? el("small", { text: hint }) : null]);
  }
  function textInput(obj, key, max, type, label) {
    var tag = type === "area" ? "textarea" : "input";
    var props = { maxlength: String(max || 200) };
    if (tag === "input") props.type = type === "email" ? "email" : "text";
    else props.rows = key === "address" ? "2" : "4";
    if (type === "link") props.placeholder = "#contact or https://…";
    var inp = el(tag, props);
    inp.value = obj[key] || "";
    inp.addEventListener("input", function () { obj[key] = inp.value; changed(false); if (key === "heading") updateHeads(); });
    return field(label, inp, type === "link" ? "Use #contact to jump to a section, or a full web address." : null);
  }
  function imageInput(obj, key, label) {
    var box = el("div", { class: "imgfld" });
    function draw() {
      box.textContent = "";
      if (obj[key]) box.appendChild(el("img", { src: obj[key], alt: "" }));
      box.appendChild(el("div", { class: "imgbtns" }, [
        el("button", { type: "button", class: "btn line sm", text: obj[key] ? "Replace photo" : "Upload photo", onclick: function () { pickImage(function (u) { obj[key] = u; draw(); changed(false); }); } }),
        obj[key] ? el("button", { type: "button", class: "btn ghost sm", text: "Remove", onclick: function () { obj[key] = ""; draw(); changed(false); } }) : null
      ]));
    }
    draw();
    return el("div", { class: "fld" }, [el("span", { text: label }), box]);
  }
  function itemsInput(sec) {
    var wrap = el("div", { class: "items" });
    sec.items = sec.items || [];
    sec.items.forEach(function (it, i) {
      wrap.appendChild(el("div", { class: "item" }, [
        textInput(it, "title", 80, "text", "Title " + (i + 1)),
        textInput(it, "text", 500, "area", "Description"),
        el("button", { type: "button", class: "btn ghost sm", text: "Remove item", onclick: function () { sec.items.splice(i, 1); changed(true); } })
      ]));
    });
    if (sec.items.length < 12) wrap.appendChild(el("button", { type: "button", class: "btn line sm", text: "+ Add item", onclick: function () { sec.items.push({ title: "New item", text: "Describe it here." }); changed(true); } }));
    return el("div", { class: "fld" }, [el("span", { text: "Items" }), wrap]);
  }
  function imagesInput(sec) {
    var grid = el("div", { class: "thumbs" });
    sec.images = sec.images || [];
    sec.images.forEach(function (src, i) {
      grid.appendChild(el("div", { class: "thumb" }, [el("img", { src: src, alt: "" }), el("button", { type: "button", class: "x", title: "Remove photo", "aria-label": "Remove photo", text: "×", onclick: function () { sec.images.splice(i, 1); changed(true); } })]));
    });
    if (sec.images.length < 12) grid.appendChild(el("button", { type: "button", class: "thumb add", text: "+ Add photo", onclick: function () { pickImage(function (u) { sec.images.push(u); changed(true); }); } }));
    return el("div", { class: "fld" }, [el("span", { text: "Photos (up to 12)" }), grid]);
  }

  /* ---------- panel ---------- */
  var open = {};
  var headEls = [];
  function updateHeads() { headEls.forEach(function (o) { o.el.textContent = o.sec.heading || "(no heading)"; }); }

  function renderPanel() {
    var keepScroll = panel.scrollTop;
    panel.textContent = "";
    headEls = [];

    /* Site details */
    panel.appendChild(el("section", { class: "pbox" }, [
      el("h2", { text: "Website details" }),
      textInput(S, "title", 80, "text", "Website name"),
      textInput(S, "tagline", 120, "text", "Tagline (footer)"),
      textInput(S, "description", 200, "area", "Search engine description")
    ]));

    /* Address */
    var slugInp = el("input", { type: "text", maxlength: "40", value: slug, "aria-label": "Website address" });
    var slugMsg = el("small", { text: "Changing this changes your live link." });
    panel.appendChild(el("section", { class: "pbox" }, [
      el("h2", { text: "Web address" }),
      el("div", { class: "addr" }, [el("span", { text: "dropline.us/s/" }), slugInp]),
      el("div", { class: "row" }, [slugMsg, el("button", { type: "button", class: "btn line sm", text: "Save address", onclick: function () {
        api("slug", { slug: slugInp.value.trim().toLowerCase() }).then(function (d) { slug = d.slug; syncPublishUi(); slugMsg.textContent = "Saved: dropline.us" + d.url; slugMsg.className = "ok"; })
          .catch(function (e) { slugMsg.textContent = e.message; slugMsg.className = "err"; });
      } })])
    ]));

    /* Design */
    var sw = el("div", { class: "swatches", role: "radiogroup", "aria-label": "Color theme" });
    Object.keys(init.themes).forEach(function (k) {
      var t = init.themes[k];
      sw.appendChild(el("button", { type: "button", role: "radio", "aria-checked": S.theme === k ? "true" : "false", class: "sw" + (S.theme === k ? " on" : ""), title: t.name,
        style: "--a:" + t.accent + ";--b:" + t.bg + ";--c:" + t.ink, onclick: function () { S.theme = k; changed(true); } }, [el("i"), el("span", { text: t.name })]));
    });
    var fontSel = el("select", { "aria-label": "Font style" });
    Object.keys(init.fonts).forEach(function (k) { var o = el("option", { value: k, text: init.fonts[k] }); if (S.font === k) o.selected = true; fontSel.appendChild(o); });
    fontSel.addEventListener("change", function () { S.font = fontSel.value; changed(false); });
    panel.appendChild(el("section", { class: "pbox" }, [el("h2", { text: "Design" }), el("div", { class: "fld" }, [el("span", { text: "Colors" }), sw]), field("Font style", fontSel)]));

    /* Sections */
    var list = el("section", { class: "pbox" }, [el("h2", { text: "Sections" }), el("p", { class: "hint", text: "Open a section to edit it. Use the arrows to change the order." })]);
    S.sections.forEach(function (sec, i) {
      var key = i + ":" + sec.type;
      var head = el("b", { text: sec.heading || "(no heading)" });
      headEls.push({ el: head, sec: sec });
      var body = el("div", { class: "sbody" });
      (FIELDS[sec.type] || []).forEach(function (f) {
        if (f[2] === "image") body.appendChild(imageInput(sec, f[0], f[1]));
        else if (f[2] === "items") body.appendChild(itemsInput(sec));
        else if (f[2] === "images") body.appendChild(imagesInput(sec));
        else body.appendChild(textInput(sec, f[0], f[3], f[2], f[1]));
      });
      var det = el("details", { class: "sec" }, [
        el("summary", {}, [el("span", { class: "stype", text: LABELS[sec.type] || sec.type }), head]),
        el("div", { class: "sctl" }, [
          el("button", { type: "button", class: "btn ghost sm", text: "↑ Up", disabled: i === 0, onclick: function () { S.sections.splice(i - 1, 0, S.sections.splice(i, 1)[0]); changed(true); } }),
          el("button", { type: "button", class: "btn ghost sm", text: "↓ Down", disabled: i === S.sections.length - 1, onclick: function () { S.sections.splice(i + 1, 0, S.sections.splice(i, 1)[0]); changed(true); } }),
          el("button", { type: "button", class: "btn ghost sm red", text: "Delete", onclick: function () { S.sections.splice(i, 1); changed(true); } })
        ]),
        body
      ]);
      if (open[key]) det.open = true;
      det.addEventListener("toggle", function () { open[key] = det.open; });
      list.appendChild(det);
    });
    var addSel = el("select", { "aria-label": "Section type to add" });
    Object.keys(LABELS).forEach(function (k) { addSel.appendChild(el("option", { value: k, text: LABELS[k] })); });
    list.appendChild(el("div", { class: "addrow" }, [addSel, el("button", { type: "button", class: "btn dark sm", text: "+ Add section", disabled: S.sections.length >= 20, onclick: function () {
      var b = JSON.parse(JSON.stringify(init.blanks[addSel.value]));
      S.sections.push(b); open[(S.sections.length - 1) + ":" + b.type] = true; changed(true);
      setTimeout(function () { panel.scrollTop = panel.scrollHeight; }, 30);
    } })]));
    panel.appendChild(list);
    panel.scrollTop = keepScroll;
  }

  syncPublishUi();
  renderPanel();
  refreshPreview();
})();
