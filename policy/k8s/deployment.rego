package main

import rego.v1

# Las reglas aplican solo a Deployments: un Service no tiene pod spec.
es_deployment if {
	input.kind == "Deployment"
}

# Riesgo: sin limits un contenedor puede consumir CPU/RAM sin cota y degradar al nodo (DoS por recursos).
deny contains msg if {
	es_deployment
	some i
	container := input.spec.template.spec.containers[i]
	not container.resources.limits
	msg := sprintf("El contenedor '%s' debe definir resources.limits", [container.name])
}

# Riesgo: sin readinessProbe Kubernetes puede enviar trafico a un pod que aun no esta listo.
deny contains msg if {
	es_deployment
	some i
	container := input.spec.template.spec.containers[i]
	not container.readinessProbe
	msg := sprintf("El contenedor '%s' debe definir readinessProbe", [container.name])
}

# Riesgo: correr como root dentro del pod facilita escalada de privilegios y acceso al host.
deny contains msg if {
	es_deployment
	some i
	container := input.spec.template.spec.containers[i]
	not container.securityContext.runAsNonRoot
	msg := sprintf("El contenedor '%s' debe definir securityContext.runAsNonRoot", [container.name])
}

# Riesgo: correr como root dentro del pod facilita escalada de privilegios y acceso al host.
deny contains msg if {
	es_deployment
	some i
	container := input.spec.template.spec.containers[i]
	container.securityContext.runAsNonRoot == false
	msg := sprintf("El contenedor '%s' debe tener securityContext.runAsNonRoot=true", [container.name])
}

# Riesgo: una sola replica deja el servicio sin disponibilidad ante un fallo o despliegue.
deny contains msg if {
	es_deployment
	input.spec.replicas < 2
	msg := sprintf("El Deployment debe tener al menos 2 replicas (tiene %v)", [input.spec.replicas])
}

# Riesgo (regla propia): el token de la cuenta de servicio se monta por defecto y permite llamar a la API de Kubernetes si el pod es comprometido.
deny contains msg if {
	es_deployment
	not input.spec.template.spec.automountServiceAccountToken == false
	msg := "El pod spec debe fijar automountServiceAccountToken: false"
}
