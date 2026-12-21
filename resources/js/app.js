// El servidor imprime las fechas en UTC (<time datetime="...Z">) y aquí se
// reemplazan por el texto formateado en la zona horaria del navegador (Intl).
const formatter = new Intl.DateTimeFormat('es', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
    timeZoneName: 'short',
});

// Botones "Mostrar/Ocultar" de los campos de contraseña: alternan el tipo del
// input y su texto accesible, sin estado en el servidor.
document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);

    if (! input) {
        return;
    }

    button.addEventListener('click', () => {
        const show = input.type === 'password';

        input.type = show ? 'text' : 'password';
        button.textContent = show ? 'Ocultar' : 'Mostrar';
        button.setAttribute('aria-pressed', String(show));
    });
});

document.querySelectorAll('time[datetime]').forEach((element) => {
    const date = new Date(element.getAttribute('datetime'));

    if (Number.isNaN(date.getTime())) {
        return;
    }

    element.textContent = formatter.format(date);
});
