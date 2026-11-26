document.addEventListener('DOMContentLoaded', function () {
  var colSel = document.getElementById('college_id');
  var progSel = document.getElementById('program_id');
  if (colSel && progSel) {
    function filterPrograms() {
      var cid = colSel.value;
      var firstVisible = null;
      progSel.querySelectorAll('option[data-college]').forEach(function (opt) {
        var match = opt.getAttribute('data-college') === cid;
        opt.hidden = !match;
        opt.disabled = !match;
        if (match && !firstVisible) firstVisible = opt;
      });
      var selOpt = progSel.options[progSel.selectedIndex];
      if (!selOpt || selOpt.disabled || (selOpt.getAttribute('data-college') && selOpt.getAttribute('data-college') !== cid)) {
        progSel.value = firstVisible ? firstVisible.value : '';
      }
    }
    colSel.addEventListener('change', filterPrograms);
    filterPrograms();
  }

  var type = document.getElementById('volunteer_type');
  if (type) {
    function toggle() {
      document.querySelectorAll('[data-for]').forEach(function (el) {
        var show = el.getAttribute('data-for') === type.value;
        el.classList.toggle('hidden', !show);
        el.querySelectorAll('input,select').forEach(function (i) { i.disabled = !show; });
      });
      if (colSel && progSel && type.value === 'student') {
        var event = new Event('change');
        colSel.dispatchEvent(event);
      }
    }
    type.addEventListener('change', toggle); toggle();
  }

  document.querySelectorAll('.skill-check').forEach(function (cb) {
    var row = cb.closest('.skill-row');
    var inputs = row.querySelectorAll('select, input[type="text"]');
    function sync() { inputs.forEach(function (el) { el.disabled = !cb.checked; }); }
    cb.addEventListener('change', sync); sync();
  });
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (ev) {
      if (!window.confirm(f.getAttribute('data-confirm'))) ev.preventDefault();
    });
  });
});
