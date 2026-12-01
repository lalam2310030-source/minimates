/*
 * Feature: Service catalog interactions.
 * How it works: Switches service gallery photos while booking links use ordinary Laravel navigation.
 */
// Feature: Catalog. Switch service photos without changing the booking destination.
document.querySelectorAll("[data-gallery-src]").forEach((button) => {
  button.addEventListener("click", () => {
    const image = document.querySelector("#service-photo");
    image.src = button.dataset.gallerySrc;
    image.alt = button.getAttribute("aria-label").replace(/^View /, "");
    document.querySelectorAll("[data-gallery-src]").forEach((item) => {
      item.classList.toggle("is-selected", item === button);
      item.setAttribute("aria-pressed", String(item === button));
    });
  });
});
