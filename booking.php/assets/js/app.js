(function () {
  const typeBox = document.getElementById("ticket-types");
  if (!typeBox) return;

  // A Set prevents duplicate seat IDs when toggling selections.
  const selected = new Set(window.preselectedSeats || []);

  function render() {
    // Rebuild submitted seat and ticket-type controls from the current selection.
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

  // Initialize seat buttons with click event listeners to toggle selection. When a seat button is clicked, it checks if the seat is already selected. If it is, the seat is removed from the selection and the button's "selected" class is removed. If it isn't, the seat is added to the selection and the button's "selected" class is added. After each click, the render function is called to update the ticket-type controls based on the current selection.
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
