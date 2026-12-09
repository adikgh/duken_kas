// Кассадағы «Тапсырыстар» (сату тізімі): ашылатын панель, іздеу және «Төледі» — saleslist.js-те.
// Смена ашық емес: төлем қабылданбайды, кассадағыдай «Сменаны ашу» терезесі (shift/ov.php) шығады
window.sh_noshift = function () {
   var ov = document.getElementById('sh_ov'); if (ov) ov.classList.remove('dsp_n')
   if (window.mess) mess(w('Open shift to take payment', 'Төлем қабылдау үшін алдымен сменаны ашыңыз'))
}
