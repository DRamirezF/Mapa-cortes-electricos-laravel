// El servidor imprime las fechas en UTC (<time datetime="...Z">) y acá se
// reemplazan por el texto formateado en la zona horaria del navegador (Intl).
const formatter = new Intl.DateTimeFormat(undefined, {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZoneName: 'short',
});

document.querySelectorAll('time[datetime]').forEach((element) => {
    const date = new Date(element.getAttribute('datetime'));

    if (Number.isNaN(date.getTime())) {
        return;
    }

    element.textContent = formatter.format(date);
});
