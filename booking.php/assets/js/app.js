(function () {
  const typeBox = document.getElementById("ticket-types");
  if (!typeBox) return;

  const selected = new Set(window.preselectedSeats || []);

  function render() {
    typeBox.innerHTML = "";
    selected.forEach((seat) => {
      const wrap = document.createElement("div");
      wrap.style.margin = "8px 0";
      wrap.innerHTML =
        '<input type="hidden" name="seats[]" value="' +
        seat +
        '"><label>' +
        seat +
        ' ticket type</label><select name="types[' +
        seat +
        ']"><option>Adult</option><option>Student</option><option>OKU</option></select>';
      typeBox.appendChild(wrap);
    });
  }

  document.querySelectorAll(".seat:not([disabled])").forEach((btn) => {
    const seat = btn.getAttribute("data-seat");
    if (selected.has(seat)) btn.classList.add("selected");
    btn.addEventListener("click", () => {
      if (selected.has(seat)) {
        selected.delete(seat);
        btn.classList.remove("selected");
      } else {
        selected.add(seat);
        btn.classList.add("selected");
      }
      render();
    });
  });
  render();
})();
