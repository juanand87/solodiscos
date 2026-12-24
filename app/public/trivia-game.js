(() => {
    const game = document.querySelector('[data-trivia]');
    if (!game) return;
    const find = name => game.querySelector('[data-trivia-' + name + ']');
    const next = find('next'), clock = find('clock'), options = find('options');
    const prompt = find('prompt'), feedback = find('feedback');
    let timer;

    async function post(action, data = {}) {
        const response = await fetch(game.dataset[action], {
            method:'POST',
            headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':game.dataset.csrf},
            body:JSON.stringify(data),
        });
        const result = await response.json();
        if (!response.ok) throw new Error(result.message || 'No pudimos continuar.');
        return result;
    }

    async function question() {
        clearInterval(timer);
        next.hidden = true;
        clock.hidden = true;
        feedback.textContent = 'Cargando pregunta…';
        options.replaceChildren();
        try {
            const round = await post('question');
            find('score').textContent = round.score;
            if (round.finished) {
                prompt.textContent = 'Completaste la trivia de hoy';
                feedback.textContent = 'Tus puntos ya están guardados. Las próximas tres preguntas estarán disponibles mañana.';
                return;
            }
            prompt.textContent = round.question;
            find('index').textContent = 'Pregunta ' + round.index + ' de 3';
            feedback.textContent = '';
            clock.hidden = false;
            let answered = false;
            const deadline = performance.now() + round.seconds * 1000;
            const buttons = round.options.map((option,index) => {
                const button = document.createElement('button');
                button.type = 'button';
                button.textContent = option;
                button.addEventListener('click',() => submit(performance.now() <= deadline ? index : null));
                options.append(button);
                return button;
            });

            async function submit(choice) {
                if (answered) return;
                answered = true;
                clearInterval(timer);
                buttons.forEach(button => { button.disabled = true; });
                try {
                    const result = await post('answer',{id:round.id,choice});
                    buttons[result.correctIndex].classList.add('is-correct');
                    if (choice !== null && choice !== result.correctIndex) buttons[choice].classList.add('is-wrong');
                    feedback.textContent = result.earned > 0 ? '¡Correcto! +' + result.earned + ' puntos.'
                        : (result.earned < 0 ? '−50 puntos. ' : '¡Se acabó el tiempo! ') + 'La respuesta era ' + round.options[result.correctIndex] + '.';
                    find('score').textContent = result.score;
                    next.textContent = round.index === 3 ? 'Ver resultado' : 'Siguiente pregunta →';
                } catch (error) {
                    feedback.textContent = error.message;
                    next.textContent = 'Continuar';
                }
                next.hidden = false;
                next.focus();
            }

            const tick = () => {
                const remaining = Math.max(0,deadline-performance.now());
                clock.textContent = Math.ceil(remaining/1000) + ' s';
                clock.classList.toggle('is-urgent',remaining <= 2000);
                if (!remaining) submit(null);
            };
            timer = setInterval(tick,100);
            tick();
        } catch (error) {
            feedback.textContent = error.message;
            next.textContent = 'Volver a intentar';
            next.hidden = false;
        }
    }
    next.addEventListener('click',question);
})();
