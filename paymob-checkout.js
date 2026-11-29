const subscriptionDialog = document.querySelector("#subscription-dialog");
const subscriptionForm = document.querySelector("#subscription-form");
const subscriptionError = document.querySelector("#subscription-error");
const checkoutButton = subscriptionForm.querySelector('button[type="submit"]');
let selectedPlan;

for (const button of document.querySelectorAll(".subscription-start")) {
  button.hidden = false;
  button.addEventListener("click", () => {
    selectedPlan = button.dataset.plan;
    const card = button.closest(".price-card");
    document.querySelector("#subscription-title").textContent = card.querySelector("h3").textContent;
    document.querySelector("#subscription-summary").textContent =
      card.querySelector(".price-value strong").textContent + " ريال سعودي عند الدفع ثم كل 30 يوماً.";
    subscriptionForm.elements.consent.checked = false;
    subscriptionError.textContent = "";
    subscriptionDialog.showModal();
    fetch("/api/paymob-subscribe.php")
      .then((response) => response.json())
      .then((status) => {
        if (subscriptionDialog.open && selectedPlan === button.dataset.plan && !status.available) {
          subscriptionError.textContent = "الدفع الإلكتروني غير متاح حالياً.";
        }
      })
      .catch(() => {});
  });
}

document.querySelector("#subscription-contact").addEventListener("click", () => subscriptionDialog.close());
document.querySelector("#subscription-close").addEventListener("click", () => subscriptionDialog.close());
subscriptionDialog.addEventListener("cancel", (event) => {
  if (checkoutButton.disabled) event.preventDefault();
});
window.addEventListener("pageshow", () => {
  checkoutButton.disabled = false;
  document.querySelector("#subscription-close").disabled = false;
});

subscriptionForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (checkoutButton.disabled) return;
  const closeButton = document.querySelector("#subscription-close");
  closeButton.disabled = true;
  checkoutButton.disabled = true;
  subscriptionError.textContent = "";
  const billing = Object.fromEntries(new FormData(subscriptionForm));
  try {
    const response = await fetch("/api/paymob-subscribe.php", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ ...billing, plan: selectedPlan, consent: billing.consent === "on" }),
    });
    const result = await response.json();
    if (!response.ok) {
      subscriptionError.textContent = result.error || "تعذّر بدء الدفع. حاول مجدداً.";
      return;
    }
    const checkoutUrl = new URL(result.checkoutUrl);
    if (checkoutUrl.origin !== "https://ksa.paymob.com" || checkoutUrl.pathname !== "/unifiedcheckout/") {
      throw new Error("Unexpected checkout URL");
    }
    window.location.assign(checkoutUrl.href);
  } catch {
    subscriptionError.textContent = "تعذّر فتح صفحة الدفع. حاول مجدداً لاحقاً.";
  } finally {
    if (subscriptionError.textContent) {
      checkoutButton.disabled = false;
      closeButton.disabled = false;
    }
  }
});

if (new URLSearchParams(location.search).get("checkout") === "returned") {
  document.querySelector("#subscription-return").hidden = false;
  history.replaceState(null, "", location.pathname + "#pricing");
}
