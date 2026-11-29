"use strict";
// Inventory-to-Procurement API. API key stays on server; conversion creates a real Procurement PR draft.
document.addEventListener("DOMContentLoaded", () => {
  const $ = id => document.getElementById(id);
  const state = { requests: [], status: "all", priority: "all", search: "", csrfToken: "", active: null, busy: false };
  const formatQty = qty => Number.isFinite(Number(qty))
    ? new Intl.NumberFormat("en-PH", { maximumFractionDigits: 3 }).format(Number(qty))
    : String(qty ?? "—");
  const make = (tag, cls = "", value) => {
    const node = document.createElement(tag);
    if (cls) node.className = cls;
    if (value !== undefined) node.textContent = String(value);
    return node;
  };
  // SQL date/time values are shown as stored, without guessing a timezone offset.
  // Deadline arithmetic uses the current Philippine calendar date, not browser timezone.
  function dateKey(value) {
    const match = /^(\d{4})-(\d{2})-(\d{2})(?:$|[ T])/.exec(String(value || "").trim());
    if (!match) return null;
    const y = Number(match[1]), m = Number(match[2]), d = Number(match[3]);
    const ms = Date.UTC(y, m - 1, d);
    const check = new Date(ms);
    return y >= 1900 && check.getUTCFullYear() === y && check.getUTCMonth() === m - 1 && check.getUTCDate() === d ? ms : null;
  }
  const dateFormatter = new Intl.DateTimeFormat("en-PH", { month: "short", day: "numeric", year: "numeric", timeZone: "UTC" });
  function formatDate(value) {
    const ms = dateKey(value);
    return ms === null ? "Not recorded" : dateFormatter.format(new Date(ms));
  }
  function formatTimestamp(value) {
    const match = /^(\d{4}-\d{2}-\d{2})[ T](\d{2}):(\d{2}):(\d{2})(?:\.\d+)?$/.exec(String(value || "").trim());
    if (!match || dateKey(match[1]) === null || +match[2] > 23 || +match[3] > 59 || +match[4] > 59) return "Not recorded";
    const h = Number(match[2]);
    return `${formatDate(match[1])} · ${h % 12 || 12}:${match[3]} ${h >= 12 ? "PM" : "AM"}`;
  }
  function manilaToday() {
    const parts = new Intl.DateTimeFormat("en-CA", { timeZone: "Asia/Manila", year: "numeric", month: "2-digit", day: "2-digit" }).formatToParts(new Date());
    const p = Object.fromEntries(parts.map(part => [part.type, part.value]));
    return Date.UTC(+p.year, +p.month - 1, +p.day);
  }
  // Phase 1E: delivery follows the same final-stage evidence as PO Order Tracking.
  function materialStatus(req) {
    const status = String(req.status || "").trim().toLowerCase();
    const tracking = String(req.material_order_tracking || "").trim().toLowerCase();
    if (status === "rejected") return { key: "rejected", label: "Rejected", terminal: true };
    if (["cancelled", "canceled"].includes(status)) return { key: "cancelled", label: "Cancelled", terminal: true };
    if (tracking === "received") return { key: "delivered", label: "Delivered", terminal: true };
    if (tracking === "partial") return { key: "partial", label: "Partially Delivered", terminal: false };
    if (tracking === "shipping") return { key: "shipping", label: "Out for Delivery", terminal: false };
    if (tracking === "verify") return { key: "verify", label: "Awaiting Receipt Verification", terminal: false };
    if (req.pr_number) return { key: "converted", label: "Converted to PR", terminal: false };
    if (["completed", "received", "delivered", "closed"].includes(status)) return { key: "verify", label: "Awaiting Receipt Verification", terminal: false };
    return { key: status, label: String(req.status || "").trim() || "Unknown status", terminal: false };
  }
  function getUrgency(req) {
    // Keep the internal closed key for the existing supplier recommendation guard.
    if (materialStatus(req).terminal) return { key: "closed", label: "", remaining: "" };
    const duration = String(req.expected_days ?? "").trim().toLowerCase().replace(/[–—−]/g, "-").replace(/\s+/g, "");
    const levels = { "2-3days": "high", "3-5days": "medium", "5-7days": "low" };
    const key = Object.prototype.hasOwnProperty.call(levels, duration) ? levels[duration] : "unknown";
    const labels = { high: "High Priority", medium: "Medium Priority", low: "Low Priority", unknown: "" };
    return { key, label: labels[key], remaining: labels[key] };
  }
  function approvalStatus(req) {
    if (!req.pr_number) return "Not yet created";
    const status = String(req.pr_status || "").toLowerCase();
    return ({ draft: "Draft — not submitted", submitted: "Pending Manager approval", pending: "Pending Manager approval", approved: "Approved", rejected: "Rejected", closed: "Closed" })[status] || req.pr_status || "Not recorded";
  }
  function timeline(req) {
    const info = getUrgency(req);
    const section = make("dl", "mr-timeline");
    const fields = [
      ["Material Request Created", formatTimestamp(req.inventory_created_at) === "Not recorded" && dateKey(req.request_date) !== null ? `${formatDate(req.request_date)} (time not recorded)` : formatTimestamp(req.inventory_created_at)],
      ["PR Created", req.pr_number ? formatTimestamp(req.pr_created_at) : "Not yet created"],
      ["Latest PR Submission", req.pr_number ? formatTimestamp(req.pr_submitted_at) : "Not yet created"],
      ["Manager Approval", approvalStatus(req)],
      ["Latest Manager Decision", req.pr_number ? formatTimestamp(req.pr_decision_at) : "Not yet created"],
      ["Inventory Expected Receive Date", formatDate(req.inventory_priority_date)],
      ["PR Required Date", req.pr_number ? formatDate(req.pr_required_date) : "Not yet created"],
      ["Expected Delivery", String(req.expected_days || "").trim() || "Not recorded"],
      ...(info.label ? [["Priority Level", info.label]] : []),
      ["Request Status", materialStatus(req).label]
    ];
    for (const [label, value] of fields) {
      const row = make("div", label === "Priority Level" ? `mr-timeline-remaining mr-urgency-${info.key}` : "");
      row.append(make("dt", "", label), make("dd", "", value));
      section.append(row);
    }
    return section;
  }
  function message(text) {
    const toast = $("materialToast");
    toast.textContent = text;
    toast.hidden = false;
    setTimeout(() => { toast.hidden = true; }, 5000);
  }

  // Retain existing layout, but make demo-only limitations explicit.
document.title = "UniProcur | Buyer Material Requests";

$("resetPreview").textContent = "Refresh Requests";
$("resetPreview").title = "Fetch latest Inventory requests";

// Keep Refresh Requests working without the test banner
const refreshButton = $("resetPreview");
document.querySelector(".mr-controls")?.appendChild(refreshButton);

// Remove testing banner
document.querySelector(".mr-demo-banner")?.remove();
  const prioritySelect = $("materialPriorityFilter");
  prioritySelect.replaceChildren(...[["All priority levels", "all"], ["High Priority", "high"], ["Medium Priority", "medium"], ["Low Priority", "low"]].map(([label, value]) => new Option(label, value)));
  const priorityLabel = document.querySelector('label[for="materialPriorityFilter"]');
  if (priorityLabel) { priorityLabel.hidden = false; priorityLabel.textContent = "Priority level"; }
  prioritySelect.hidden = false;
  prioritySelect.value = state.priority;
  const statusSelect = $("materialStatusFilter");
  statusSelect.replaceChildren(new Option("All statuses", "all"), new Option("Pending", "pending"), new Option("Converted to PR", "converted"));
  statusSelect.value = state.status;
  $("materialFilterPanel").hidden = true;
  $("materialFilterButton").setAttribute("aria-expanded", "false");

  // Do not claim the Inventory account is the Procurement Buyer's identity.
  for (const id of ["sidebarBuyerName", "topbarBuyerName"]) $(id).textContent = "Buyer";
  // Account email is supplied by the HR/profile display component.
  for (const id of ["sidebarAvatar", "topbarAvatar"]) $(id).textContent = "B";

  function render() {
    const matches = state.requests.filter(req => {
      const content = [req.request_number, req.requester_team, req.request_date, req.remarks,
        ...(req.items || []).flatMap(item => [item.item_name, item.item_code])].join(" ").toLowerCase();
      return (state.status === "all" || materialStatus(req).key === state.status) &&
        (state.priority === "all" || getUrgency(req).key === state.priority) &&
        (!state.search || content.includes(state.search));
    });
    $("materialShowingLabel").textContent = state.status === "all" ? "All Material Requests"
      : (statusSelect.options[statusSelect.selectedIndex]?.text || state.status);
    if (state.priority !== "all") {
      $("materialShowingLabel").textContent += ` · ${prioritySelect.options[prioritySelect.selectedIndex]?.text || state.priority}`;
    }
    $("materialCount").textContent = `${matches.length} request${matches.length === 1 ? "" : "s"}`;
    const cards = $("materialCards");
    cards.replaceChildren();
    if (matches.length === 0) {
      cards.append(make("p", "mr-empty", state.requests.length === 0
        ? "No Procurement Material Requests in Inventory yet."
        : "No requests match your current filter."));
      return;
    }
    for (const req of matches) {
      const card = make("article", "mr-card");
      const heading = make("div", "mr-card-top");
      const urgency = getUrgency(req);
      heading.append(make("span", "mr-request-no", req.request_number));
      if (urgency.label) {
        const badge = make("span", `mr-priority mr-urgency-${urgency.key}`, urgency.label);
        badge.title = "Based on the Expected Delivery duration selected by Inventory";
        heading.append(badge);
      }
      const lifecycle = materialStatus(req);
      const statusBadge = make("span", "mr-status", lifecycle.label);
      if (lifecycle.key === "delivered") {
        statusBadge.style.background = "#dcfce7";
        statusBadge.style.color = "#166534";
        statusBadge.style.borderColor = "#86efac";
      }
      heading.append(statusBadge);
      card.append(heading, make("h2", "mr-card-title", req.requester_team || "Inventory"));
      const items = req.items || [];
      const lines = make("ul", "mr-lines");
      for (const item of items.slice(0, 1)) {
        const li = make("li");
        li.append(make("span", "mr-item-name", item.item_name || "Unnamed material"),
          make("strong", "mr-item-qty", `${formatQty(item.quantity)} ${item.unit || ""}`));
        lines.append(li);
      }
      card.append(lines);
      if (items.length > 1) card.append(make("p", "mr-summary-extra", `+${items.length - 1} more material${items.length === 2 ? "" : "s"}`));
      if (!items.length) card.append(make("p", "mr-summary-extra", "No material lines recorded"));
      const summary = make("div", "mr-compact-summary");
      summary.append(make("span", "", `Expected Delivery: ${String(req.expected_days || "").trim() || "Not recorded"}`));
      card.append(summary);
      const actions = make("div", "mr-card-actions");
      const details = make("button", "mr-convert", "View Details");
      details.type = "button";
      details.addEventListener("click", () => showRequestDetails(req));
      actions.append(details);
      card.append(actions);
      cards.append(card);
    }
  }

  // Keep the overview compact; show actual timeline and existing actions in a modal.
  const requestDetailsDialog = make("dialog", "mr-modal mr-details-dialog");
  requestDetailsDialog.id = "materialRequestDetailsDialog";
  requestDetailsDialog.setAttribute("aria-labelledby", "materialRequestDetailsTitle");
  document.body.append(requestDetailsDialog);
  requestDetailsDialog.addEventListener("click", event => {
    if (event.target !== requestDetailsDialog) return;
    const rect = requestDetailsDialog.getBoundingClientRect();
    if (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom) requestDetailsDialog.close();
  });
  function showRequestDetails(req) {
    const dialog = requestDetailsDialog;
    dialog.replaceChildren();
    const header = make("div", "mr-modal-head");
    const titleGroup = make("div");
    const title = make("h2", "", req.request_number || "Material Request");
    title.id = "materialRequestDetailsTitle";
    titleGroup.append(make("small", "", "Material Request Details"), title);
    const close = make("button", "mr-close", "×");
    close.type = "button";
    close.setAttribute("aria-label", "Close details");
    close.addEventListener("click", () => dialog.close());
    header.append(titleGroup, close);
    const urgency = getUrgency(req);
    const status = make("p", "mr-modal-note", [req.requester_team || "Inventory", materialStatus(req).label, urgency.label].filter(Boolean).join(" · "));
    dialog.append(header, status, make("h3", "mr-modal-subtitle", "Request Timeline"), timeline(req), make("h3", "mr-modal-subtitle", "Requested Materials"));
    const materials = make("div", "mr-modal-items");
    for (const item of req.items || []) {
      const row = make("div", "mr-modal-item");
      const description = `${item.item_name || "Unnamed material"}${item.item_code ? ` (${item.item_code})` : ""}${item.size ? ` · Size: ${item.size}` : ""}`;
      row.append(make("span", "", description), make("strong", "", `${formatQty(item.quantity)} ${item.unit || ""}`));
      materials.append(row);
    }
    if (!materials.childElementCount) materials.append(make("div", "mr-modal-item", "No material lines recorded."));
    dialog.append(materials);
    // UNIPROCUR_SUPPLIER_REC_V1: read-only recommendation panel.
    if (urgency.key !== "closed" && window.UniProcurSupplierRecommendations) {
      window.UniProcurSupplierRecommendations.mountMaterial(dialog, req);
    }
    dialog.append(make("h3", "mr-modal-subtitle", "Request Information"));
    const warehouses = [...new Set((req.items || []).map(item => String(item.warehouse_name || "").trim() || (Number(item.warehouse_id) > 0 ? `Warehouse ID ${item.warehouse_id}` : "")).filter(Boolean))];
    const meta = make("dl", "mr-convert-summary mr-inventory-metadata");
    for (const [label, value] of [
      ["Destination", req.destination], ["Warehouse", warehouses.join(", ")],
      ["Recipient", req.recipient_name], ["Recipient Email", req.recipient_gmail],
      ["Expected Delivery Duration", req.expected_days], ["Remarks", req.remarks],
      ["Linked Procurement PR", req.pr_number ? `${req.pr_number} (${req.pr_status || "draft"})` : "Not yet created"]
    ]) {
      const row = make("div");
      row.append(make("dt", "", label), make("dd", "", value || "Not provided"));
      meta.append(row);
    }
    dialog.append(meta);
    const actions = make("div", "mr-modal-actions");
    const back = make("button", "mr-secondary", "Close");
    back.type = "button";
    back.addEventListener("click", () => dialog.close());
    actions.append(back);
    const action = make("button", "mr-primary", req.pr_number ? "View Linked PR" : "Review and Create PR Draft");
    action.type = "button";
    if (req.pr_number) {
      action.addEventListener("click", () => {
        window.location.href = `view-purchase-request.html?pr=${encodeURIComponent(req.pr_number)}`;
      });
    } else if (String(req.status || "").toLowerCase() === "pending") {
      action.addEventListener("click", () => { dialog.close(); showPreview(req); });
    } else {
      action.disabled = true;
      action.title = "Only Pending Inventory requests can be converted.";
    }
    actions.append(action);
    dialog.append(actions);
    if (!dialog.open) dialog.showModal();
  }

  function showPreview(req) {
    state.active = req;
    $("convertRequestNumber").textContent = req.request_number;
    $("convertRequester").textContent = req.requester_team || "Inventory";
    // Original fields from Inventory are read-only. Buyer chooses PR required date below.
    const inventoryDetails = $("convertInventoryDetails");
    if (inventoryDetails) {
      inventoryDetails.replaceChildren();
      const showDetail = (label, raw) => {
        const value = String(raw ?? "").trim() || "Not provided";
        const item = make("div");
        item.append(make("dt", "", label), make("dd", "", value));
        inventoryDetails.append(item);
      };
      const warehouses = [...new Set((req.items || []).map(item => {
        const name = String(item.warehouse_name || "").trim();
        const place = String(item.warehouse_location || "").trim();
        if (name) return place ? `${name} (${place})` : name;
        return Number(item.warehouse_id) > 0 ? `Warehouse ID ${item.warehouse_id} (name unavailable)` : "";
      }).filter(Boolean))];
      const estimate = [req.expected_days, req.expected_receive_date]
        .map(value => String(value || "").trim()).filter(Boolean).join(" · ");
      showDetail("Destination / Department", req.destination);
      showDetail("Inventory-selected warehouse", warehouses.join(" · "));
      showDetail("Send to / Recipient", req.recipient_name);
      showDetail("Recipient Gmail", req.recipient_gmail);
      showDetail("Inventory expected delivery", estimate);
      showDetail("Material Request Created", formatTimestamp(req.inventory_created_at));
      if (getUrgency(req).label) showDetail("Priority Level", getUrgency(req).label);
      showDetail("Inventory remarks (original)", req.remarks);
    }
    const lines = make("div", "mr-modal-items");
    for (const item of req.items || []) {
      const line = make("div", "mr-modal-item");
      const itemDescription = `${item.item_name} (${item.item_code || "No code"})`
        + (item.size ? ` · Size: ${item.size}` : "")
        + (item.warehouse_name ? ` · Warehouse: ${item.warehouse_name}` : "");
      line.append(make("span", "", itemDescription),
        make("strong", "", `${formatQty(item.quantity)} ${item.unit}`));
      lines.append(line);
    }
    $("convertMaterials").replaceChildren(lines);
    $("confirmConvert").disabled = false;
    $("confirmConvert").textContent = "Create PR Draft";
    $("confirmConvert").title = "Save a new linked PR draft into Procurement MySQL";
    $("inventoryRequiredDate").value = "";
    $("inventoryRequiredDate").min = new Date().toLocaleDateString("sv-SE");
    $("inventoryJustification").value = req.remarks
      ? `Inventory request ${req.request_number}: ${req.remarks}`
      : `Purchase of raw materials requested by Inventory (${req.request_number}).`;
    const dialog = $("convertDialog");
    if (typeof dialog.showModal === "function") dialog.showModal();
    else dialog.setAttribute("open", "");
  }
  // Add required draft fields to the existing preview modal without changing the HTML structure.
  const detailRow = document.createElement("div");
  detailRow.className = "mr-conversion-inputs";
  detailRow.style.margin = "12px 0";
  const dateLabel = make("label", "mr-field", "Required Date (Buyer chooses):");
  dateLabel.htmlFor = "inventoryRequiredDate";
  const requiredInput = make("input");
  requiredInput.id = "inventoryRequiredDate";
  requiredInput.type = "date";
  requiredInput.required = true;
  requiredInput.style.cssText = "display:block;width:100%;margin-top:6px;margin-bottom:12px;padding:10px;border:1px solid #ccc;border-radius:7px;box-sizing:border-box";
  const reasonLabel = make("label", "mr-field", "Justification (editable):");
  reasonLabel.htmlFor = "inventoryJustification";
  const reasonInput = make("textarea");
  reasonInput.id = "inventoryJustification";
  reasonInput.maxLength = 5000;
  reasonInput.rows = 3;
  reasonInput.required = true;
  reasonInput.style.cssText = "display:block;width:100%;margin-top:6px;padding:10px;border:1px solid #ccc;border-radius:7px;box-sizing:border-box";
  detailRow.append(dateLabel, requiredInput, reasonLabel, reasonInput);
  $("convertMaterials").insertAdjacentElement("afterend", detailRow);
  const modalNote = document.querySelector("#convertDialog .mr-modal-note");
  if (modalNote) modalNote.textContent = "Review the Inventory material lines and choose the Required Date before creating a real Procurement PR draft.";
  const disclaimer = document.querySelector("#convertDialog .mr-modal-disclaimer");
  if (disclaimer) disclaimer.textContent = "Creates a real Draft PR in Procurement MySQL. Inventory stock and request status will NOT change. Only submit the PR to Manager after reviewing item codes, quantities and date.";
  const statusText = document.querySelector("#convertDialog .mr-convert-summary div:nth-child(3) dd");
  if (statusText) statusText.textContent = "Will create a Draft PR";
  const modalHead = document.querySelector("#convertDialog .mr-modal-head small");
  if (modalHead) modalHead.textContent = "Inventory → Procurement";

  $("confirmConvert").addEventListener("click", async () => {
    if (state.busy || !state.active) return;
    const req = state.active;
    const requiredDate = $("inventoryRequiredDate").value;
    const justification = $("inventoryJustification").value.trim();
    if (!requiredDate) { message("Please choose the PR Required Date."); $("inventoryRequiredDate").focus(); return; }
    if (requiredDate < new Date().toLocaleDateString("sv-SE")) { message("Required Date cannot be in the past."); return; }
    if (!justification) { message("Enter a justification before creating the draft."); $("inventoryJustification").focus(); return; }
    if (!state.csrfToken) { message("Please refresh requests to restore the conversion session."); return; }

    const hasPreviousDraft = localStorage.getItem("uniprocur_saved_pr_record_id") ||
      localStorage.getItem("uniprocur_new_pr_draft") ||
      sessionStorage.getItem("uniprocur_new_pr_working");
    if (hasPreviousDraft && !window.confirm("You have another active PR draft in this browser. Any previously saved MySQL draft stays intact, but this Inventory request will replace your active browser draft. Continue?")) return;
    state.busy = true;
    $("confirmConvert").disabled = true;
    $("confirmConvert").textContent = "Creating Draft...";
    try {
      const response = await fetch("../database/convert-inventory-request-to-pr.php", {
        method: "POST",
        credentials: "same-origin",
        cache: "no-store",
        headers: { "Content-Type": "application/json", "Accept": "application/json", "X-CSRF-Token": state.csrfToken },
        body: JSON.stringify({ request_number: req.request_number, required_date: requiredDate, justification })
      });
      const result = await response.json();
      if (!response.ok || result.success !== true) throw new Error(result.message || "Could not create PR draft.");
      // The existing PR form's own save mechanism will edit this exact MySQL draft.
      sessionStorage.removeItem("uniprocur_new_pr_working");
      sessionStorage.removeItem("uniprocur_selected_pr_item");
      localStorage.setItem("uniprocur_saved_pr_record_id", String(result.pr_id));
      localStorage.setItem("uniprocur_new_pr_draft", JSON.stringify({
        requestId: result.pr_id,
        requestNumber: result.pr_number,
        requiredDate: result.required_date,
        justification: result.justification,
        items: result.items,
        attachments: []
      }));
      window.location.href = "new-purchase-request.html";
    } catch (error) {
      message(error.message || "Cannot create PR draft.");
      $("confirmConvert").disabled = false;
      $("confirmConvert").textContent = "Create PR Draft";
      if (/already has|already linked|already converted/i.test(error.message || "")) {
        load();
      }
    } finally {
      state.busy = false;
    }
  });

  document.querySelectorAll("[data-close-dialog]").forEach(button => {
    button.addEventListener("click", () => {
      const dialog = $(button.dataset.closeDialog);
      if (typeof dialog.close === "function") dialog.close();
      else dialog.removeAttribute("open");
    });
  });
  $("convertDialog").addEventListener("click", event => {
    if (event.target === $("convertDialog")) $("convertDialog").close();
  });
  $("rejectForm").addEventListener("submit", event => event.preventDefault());
  $("notificationButton").addEventListener("click", () => message("Inventory notification sync is not connected yet."));

  $("materialFilterButton").addEventListener("click", () => {
    const panel = $("materialFilterPanel");
    panel.hidden = !panel.hidden;
    $("materialFilterButton").setAttribute("aria-expanded", String(!panel.hidden));
  });
  $("applyMaterialFilters").addEventListener("click", () => {
    state.status = statusSelect.value;
    state.priority = prioritySelect.value;
    $("materialFilterPanel").hidden = true;
    $("materialFilterButton").setAttribute("aria-expanded", "false");
    render();
  });
  $("clearMaterialFilters").addEventListener("click", () => {
    state.status = "all";
    statusSelect.value = "all";
    state.priority = "all";
    prioritySelect.value = "all";
    $("materialSearch").value = "";
    state.search = "";
    $("materialFilterPanel").hidden = true;
    $("materialFilterButton").setAttribute("aria-expanded", "false");
    render();
  });
  $("materialSearchForm").addEventListener("submit", event => {
    event.preventDefault();
    state.search = $("materialSearch").value.trim().toLowerCase();
    render();
  });
  $("materialSearch").addEventListener("input", event => {
    state.search = event.target.value.trim().toLowerCase();
    render();
  });

  async function load() {
    if (refreshButton.disabled) return;
    refreshButton.disabled = true;
    refreshButton.textContent = "Refreshing...";
    $("materialCards").replaceChildren(make("p", "mr-loading", "Loading actual Inventory requests…"));
    try {
      const response = await fetch("../database/get-inventory-material-requests.php", {
        method: "GET", cache: "no-store", credentials: "same-origin",
        headers: { Accept: "application/json" }
      });
      const data = await response.json();
      if (!response.ok || data.success !== true || !Array.isArray(data.data)) {
        throw new Error(data.message || "Inventory requests could not be loaded.");
      }
      state.csrfToken = String(data.conversion_csrf_token || "");
      state.requests = data.data.map(req => ({
        ...req,
        status: String(req.status || ""),
        items: Array.isArray(req.items) ? req.items : []
      }));
      const statuses = new Map([["pending", "Pending"], ["converted", "Converted to PR"]]);
      for (const req of state.requests) {
        const status = materialStatus(req);
        if (status.key && status.key !== "all") statuses.set(status.key, status.label);
      }
      statusSelect.replaceChildren(new Option("All statuses", "all"), ...Array.from(statuses, ([key, label]) => new Option(label, key)));
      if (![...statusSelect.options].some(option => option.value === state.status)) state.status = "all";
      statusSelect.value = state.status;
      render();
    } catch (error) {
      state.csrfToken = "";
      state.requests = [];
      $("materialCards").replaceChildren(make("p", "mr-empty", `Inventory connection failed: ${error.message}`));
      $("materialCount").textContent = "Connection failed";
    } finally {
      refreshButton.disabled = false;
      refreshButton.textContent = "Refresh Requests";
    }
  }
  $("resetPreview").addEventListener("click", load);
  load();
});
