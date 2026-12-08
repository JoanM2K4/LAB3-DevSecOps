package main

import rego.v1

# Riesgo: una imagen sin etiqueta fija deriva en versiones inesperadas y rompe reproducibilidad.
deny contains msg if {
	some i
	input[i].Cmd == "from"
	val := input[i].Value[0]
	not contains(val, ":")
	msg := sprintf("La imagen base '%s' debe declarar una etiqueta de version fija", [val])
}

# Riesgo: :latest es mutable; otra construccion puede traer codigo distinto sin aviso.
deny contains msg if {
	some i
	input[i].Cmd == "from"
	val := input[i].Value[0]
	endswith(lower(val), ":latest")
	msg := sprintf("La imagen base '%s' no debe usar la etiqueta mutable :latest", [val])
}

# Riesgo: sin USER explicito el proceso corre como root por defecto dentro del contenedor.
deny contains msg if {
	count({i | input[i].Cmd == "user"}) == 0
	msg := "El Dockerfile debe declarar una instruccion USER distinta de root"
}

# Riesgo: correr como root permite escalada y acceso total al filesystem del contenedor.
deny contains msg if {
	some i
	input[i].Cmd == "user"
	val := input[i].Value[0]
	lower(val) == "root"
	msg := "El USER no debe ser root"
}

# Riesgo (regla propia): un nombre sin UID explicito depende de /etc/passwd y puede mapear a UID 0; exigir UID numerico >= 1000 evita ambiguedad y privilegios.
deny contains msg if {
	some i
	input[i].Cmd == "user"
	val := input[i].Value[0]
	not uid_valido(val)
	msg := sprintf("USER '%s' debe ser un UID numerico >= 1000 (no nombre sin UID ni UID privilegiado)", [val])
}

uid_valido(val) if {
	regex.match(`^[0-9]+$`, val)
	to_number(val) >= 1000
}

# Riesgo (regla propia): sin HEALTHCHECK el orquestador no detecta un proceso vivo pero incapaz de servir trafico.
deny contains msg if {
	count({i | input[i].Cmd == "healthcheck"}) == 0
	msg := "El Dockerfile debe declarar una instruccion HEALTHCHECK"
}
