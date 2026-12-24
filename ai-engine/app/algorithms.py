from __future__ import annotations

import importlib.util
import logging
from dataclasses import dataclass, field
from typing import Any, Callable

import numpy as np

logger = logging.getLogger("betly.ai.algorithms")


class AlgorithmUnavailable(RuntimeError):
    """Raised when an optional algorithm dependency is not installed."""


@dataclass(frozen=True)
class AlgorithmSpec:
    key: str
    label: str
    family: str
    tasks: tuple[str, ...]
    requires_scaling: bool = False
    optional_dependency: str | None = None
    description: str = ""
    default_hyperparameters: dict[str, Any] = field(default_factory=dict)


ALGORITHMS: dict[str, AlgorithmSpec] = {
    "xgboost": AlgorithmSpec(
        "xgboost",
        "XGBoost",
        "gradient_boosting",
        ("classification", "regression"),
        description="Regularised gradient-boosted trees; incumbent production family for football.",
        default_hyperparameters={
            "n_estimators": 140,
            "max_depth": 2,
            "learning_rate": 0.03,
            "subsample": 0.8,
            "colsample_bytree": 0.8,
            "min_child_weight": 5,
            "reg_lambda": 3.0,
            "reg_alpha": 0.5,
            "n_jobs": 2,
        },
    ),
    "lightgbm": AlgorithmSpec(
        "lightgbm",
        "LightGBM",
        "gradient_boosting",
        ("classification", "regression"),
        optional_dependency="lightgbm",
        description="Leaf-wise gradient boosting; optional Python package lightgbm.",
        default_hyperparameters={
            "n_estimators": 140,
            "max_depth": 3,
            "num_leaves": 7,
            "learning_rate": 0.03,
            "subsample": 0.8,
            "colsample_bytree": 0.8,
            "min_child_samples": 10,
            "reg_lambda": 3.0,
            "n_jobs": 2,
            "verbosity": -1,
        },
    ),
    "catboost": AlgorithmSpec(
        "catboost",
        "CatBoost",
        "gradient_boosting",
        ("classification", "regression"),
        optional_dependency="catboost",
        description="Ordered boosting with categorical handling; optional Python package catboost.",
        default_hyperparameters={
            "iterations": 140,
            "depth": 3,
            "learning_rate": 0.04,
            "l2_leaf_reg": 6.0,
            "verbose": False,
            "thread_count": 2,
            "allow_writing_files": False,
        },
    ),
    "logistic_regression": AlgorithmSpec(
        "logistic_regression",
        "Logistic Regression",
        "linear",
        ("classification",),
        requires_scaling=True,
        description="L2-regularised linear classifier with calibrated probabilities.",
        default_hyperparameters={"C": 0.5, "max_iter": 500, "solver": "lbfgs"},
    ),
    "linear_regression": AlgorithmSpec(
        "linear_regression",
        "Linear Regression",
        "linear",
        ("regression",),
        requires_scaling=True,
        description="Ordinary least squares regression baseline.",
        default_hyperparameters={},
    ),
    "ridge_regression": AlgorithmSpec(
        "ridge_regression",
        "Ridge Regression",
        "linear",
        ("regression",),
        requires_scaling=True,
        description="L2-penalised linear regression.",
        default_hyperparameters={"alpha": 1.0},
    ),
    "lasso_regression": AlgorithmSpec(
        "lasso_regression",
        "Lasso Regression",
        "linear",
        ("regression",),
        requires_scaling=True,
        description="L1-penalised linear regression.",
        default_hyperparameters={"alpha": 0.01, "max_iter": 5000},
    ),
    "elastic_net": AlgorithmSpec(
        "elastic_net",
        "Elastic Net",
        "linear",
        ("regression",),
        requires_scaling=True,
        description="Combined L1/L2 regularised linear regression.",
        default_hyperparameters={"alpha": 0.01, "l1_ratio": 0.5, "max_iter": 5000},
    ),
    "random_forest": AlgorithmSpec(
        "random_forest",
        "Random Forest",
        "tree",
        ("classification", "regression"),
        description="Bootstrap-aggregated decision trees for classifier or regressor targets.",
        default_hyperparameters={
            "n_estimators": 120,
            "max_depth": 6,
            "min_samples_leaf": 4,
            "max_features": "sqrt",
            "n_jobs": 2,
        },
    ),
    "extra_trees": AlgorithmSpec(
        "extra_trees",
        "Extra Trees",
        "tree",
        ("classification", "regression"),
        description="Extremely randomised trees for classifier or regressor targets.",
        default_hyperparameters={
            "n_estimators": 120,
            "max_depth": 6,
            "min_samples_leaf": 4,
            "max_features": "sqrt",
            "n_jobs": 2,
        },
    ),
    "mlp": AlgorithmSpec(
        "mlp",
        "Multi-Layer Perceptron",
        "neural",
        ("classification", "regression"),
        requires_scaling=True,
        description="Shallow neural network with one hidden layer.",
        default_hyperparameters={
            "hidden_layer_sizes": (32,),
            "alpha": 0.01,
            "learning_rate_init": 0.01,
            "max_iter": 300,
            "early_stopping": True,
            "n_iter_no_change": 12,
        },
    ),
    "deep_neural_network": AlgorithmSpec(
        "deep_neural_network",
        "Deep Neural Network",
        "neural",
        ("classification", "regression"),
        requires_scaling=True,
        description="Deeper multi-layer perceptron for non-linear interactions.",
        default_hyperparameters={
            "hidden_layer_sizes": (64, 32, 16),
            "alpha": 0.02,
            "learning_rate_init": 0.005,
            "max_iter": 400,
            "early_stopping": True,
            "n_iter_no_change": 15,
        },
    ),
    "lstm": AlgorithmSpec(
        "lstm",
        "LSTM",
        "sequence",
        ("classification", "regression"),
        requires_scaling=True,
        optional_dependency="torch",
        description="PyTorch LSTM encoder over feature timesteps with a classification or regression head.",
        default_hyperparameters={
            "hidden_size": 32,
            "num_layers": 1,
            "epochs": 25,
            "batch_size": 32,
            "learning_rate": 0.01,
            "dropout": 0.0,
            "weight_decay": 0.0001,
        },
    ),
    "gru": AlgorithmSpec(
        "gru",
        "GRU",
        "sequence",
        ("classification", "regression"),
        requires_scaling=True,
        optional_dependency="torch",
        description="PyTorch GRU encoder over feature timesteps with a classification or regression head.",
        default_hyperparameters={
            "hidden_size": 32,
            "num_layers": 1,
            "epochs": 25,
            "batch_size": 32,
            "learning_rate": 0.01,
            "dropout": 0.0,
            "weight_decay": 0.0001,
        },
    ),
    "transformer": AlgorithmSpec(
        "transformer",
        "Transformer",
        "sequence",
        ("classification", "regression"),
        requires_scaling=True,
        optional_dependency="torch",
        description="PyTorch Transformer encoder over feature timesteps with a classification or regression head.",
        default_hyperparameters={
            "hidden_size": 32,
            "num_layers": 1,
            "n_heads": 2,
            "epochs": 25,
            "batch_size": 32,
            "learning_rate": 0.01,
            "dropout": 0.0,
            "weight_decay": 0.0001,
        },
    ),
}

ALGORITHM_ALIASES: dict[str, str] = {
    "xgb": "xgboost",
    "xgbclassifier": "xgboost",
    "xgbregressor": "xgboost",
    "lgbm": "lightgbm",
    "light_gbm": "lightgbm",
    "lightgbmclassifier": "lightgbm",
    "catboostclassifier": "catboost",
    "catboostregressor": "catboost",
    "logistic": "logistic_regression",
    "logreg": "logistic_regression",
    "logisticregression": "logistic_regression",
    "linear": "linear_regression",
    "linearregression": "linear_regression",
    "ridge": "ridge_regression",
    "ridgeregression": "ridge_regression",
    "lasso": "lasso_regression",
    "lassoregression": "lasso_regression",
    "elastic_net_regression": "elastic_net",
    "elasticnet": "elastic_net",
    "random_forest_classifier": "random_forest",
    "random_forest_regressor": "random_forest",
    "randomforest": "random_forest",
    "random_forests": "random_forest",
    "extra_trees_classifier": "extra_trees",
    "extra_trees_regressor": "extra_trees",
    "extratrees": "extra_trees",
    "extra_tree": "extra_trees",
    "mlp_classifier": "mlp",
    "mlp_regressor": "mlp",
    "multi_layer_perceptron": "mlp",
    "neural_network": "mlp",
    "dnn": "deep_neural_network",
    "deep_neural_networks": "deep_neural_network",
    "deep_mlp": "deep_neural_network",
    "deep": "deep_neural_network",
    "long_short_term_memory": "lstm",
    "gated_recurrent_unit": "gru",
    "transformer_model": "transformer",
}


def normalize_algorithm(name: str) -> str:
    raw = (name or "").strip().lower().replace("-", "_").replace(" ", "_")
    if raw in ALGORITHM_ALIASES:
        return ALGORITHM_ALIASES[raw]
    return raw


def dependency_available(module_name: str | None) -> bool:
    if not module_name:
        return True
    try:
        return importlib.util.find_spec(module_name) is not None
    except (ImportError, ValueError):
        return False


def algorithm_available(algorithm: str) -> tuple[bool, str | None]:
    key = normalize_algorithm(algorithm)
    spec = ALGORITHMS.get(key)
    if spec is None:
        return False, f"Unknown algorithm '{algorithm}'."
    if spec.optional_dependency and not dependency_available(spec.optional_dependency):
        return False, f"Optional dependency '{spec.optional_dependency}' is not installed."
    return True, None


def algorithm_supports(algorithm: str, task: str) -> bool:
    key = normalize_algorithm(algorithm)
    spec = ALGORITHMS.get(key)
    if spec is None:
        return False
    return task in spec.tasks


def compatible_algorithms(task: str, family_filter: tuple[str, ...] | None = None) -> list[str]:
    compatible: list[str] = []
    for key, spec in ALGORITHMS.items():
        if task not in spec.tasks:
            continue
        if spec.family == "sequence":
            continue
        if family_filter is not None and spec.family not in family_filter:
            continue
        compatible.append(key)
    return compatible


def algorithm_catalog() -> list[dict[str, Any]]:
    catalog: list[dict[str, Any]] = []
    for key, spec in ALGORITHMS.items():
        available, reason = algorithm_available(key)
        catalog.append(
            {
                "key": key,
                "label": spec.label,
                "family": spec.family,
                "tasks": list(spec.tasks),
                "requires_scaling": spec.requires_scaling,
                "optional_dependency": spec.optional_dependency,
                "available": available,
                "availability_reason": reason,
                "description": spec.description,
                "default_hyperparameters": _serialisable(spec.default_hyperparameters),
            }
        )
    return catalog


def _serialisable(value: Any) -> Any:
    if isinstance(value, tuple):
        return list(value)
    if isinstance(value, dict):
        return {key: _serialisable(item) for key, item in value.items()}
    return value


def _resolved_hyperparameters(key: str, overrides: dict[str, Any] | None) -> dict[str, Any]:
    spec = ALGORITHMS[key]
    params = dict(spec.default_hyperparameters)
    if overrides:
        for name, value in overrides.items():
            if name in {"random_state", "random_seed"}:
                continue
            if isinstance(params.get(name), tuple) and isinstance(value, list):
                value = tuple(value)
            params[name] = value
    return params


def _require_available(key: str) -> None:
    available, reason = algorithm_available(key)
    if not available:
        raise AlgorithmUnavailable(reason or f"Algorithm '{key}' is unavailable.")


def build_estimator(
    algorithm: str,
    task: str,
    seed: int = 42,
    hyperparameters: dict[str, Any] | None = None,
) -> tuple[Any, dict[str, Any]]:
    """Create a fresh scikit-learn-compatible estimator for a task.

    Returns the estimator and the exact hyperparameters used so the registry
    records what was trained rather than only what was requested.
    """
    key = normalize_algorithm(algorithm)
    if key not in ALGORITHMS:
        raise ValueError(f"Unknown algorithm '{algorithm}'.")
    _require_available(key)
    spec = ALGORITHMS[key]
    if task not in spec.tasks:
        raise ValueError(f"Algorithm '{key}' does not support task '{task}'.")

    params = _resolved_hyperparameters(key, hyperparameters)
    params.pop("random_state", None)

    estimator: Any
    if key == "xgboost":
        from xgboost import XGBClassifier, XGBRegressor

        if task == "classification":
            classifier_params = dict(params)
            classifier_params.pop("random_state", None)
            estimator = XGBClassifier(
                objective="multi:softprob",
                eval_metric="mlogloss",
                random_state=seed,
                verbosity=0,
                **classifier_params,
            )
        else:
            reg_params = dict(params)
            reg_params.pop("random_state", None)
            objective = reg_params.pop("objective", "reg:squarederror")
            eval_metric = reg_params.pop("eval_metric", "rmse")
            estimator = XGBRegressor(
                objective=str(objective),
                eval_metric=str(eval_metric),
                random_state=seed,
                verbosity=0,
                **reg_params,
            )
    elif key == "lightgbm":
        try:
            from lightgbm import LGBMClassifier, LGBMRegressor
        except ImportError as exc:  # pragma: no cover - optional dependency
            raise AlgorithmUnavailable("Optional dependency 'lightgbm' is not installed.") from exc

        params.pop("random_state", None)
        if task == "classification":
            estimator = LGBMClassifier(random_state=seed, **params)
        else:
            estimator = LGBMRegressor(random_state=seed, **params)
    elif key == "catboost":
        try:
            from catboost import CatBoostClassifier, CatBoostRegressor
        except ImportError as exc:  # pragma: no cover - optional dependency
            raise AlgorithmUnavailable("Optional dependency 'catboost' is not installed.") from exc

        params.pop("random_state", None)
        if task == "classification":
            estimator = CatBoostClassifier(random_seed=seed, **params)
        else:
            estimator = CatBoostRegressor(random_seed=seed, **params)
    elif key == "logistic_regression":
        from sklearn.linear_model import LogisticRegression

        estimator = LogisticRegression(random_state=seed, **params)
    elif key == "linear_regression":
        from sklearn.linear_model import LinearRegression

        params.pop("random_state", None)
        estimator = LinearRegression(**params)
    elif key == "ridge_regression":
        from sklearn.linear_model import Ridge

        estimator = Ridge(random_state=seed, **params)
    elif key == "lasso_regression":
        from sklearn.linear_model import Lasso

        estimator = Lasso(random_state=seed, **params)
    elif key == "elastic_net":
        from sklearn.linear_model import ElasticNet

        estimator = ElasticNet(random_state=seed, **params)
    elif key == "random_forest":
        from sklearn.ensemble import RandomForestClassifier, RandomForestRegressor

        params.pop("random_state", None)
        if task == "classification":
            estimator = RandomForestClassifier(random_state=seed, **params)
        else:
            estimator = RandomForestRegressor(random_state=seed, **params)
    elif key == "extra_trees":
        from sklearn.ensemble import ExtraTreesClassifier, ExtraTreesRegressor

        params.pop("random_state", None)
        if task == "classification":
            estimator = ExtraTreesClassifier(random_state=seed, **params)
        else:
            estimator = ExtraTreesRegressor(random_state=seed, **params)
    elif key in {"mlp", "deep_neural_network"}:
        from sklearn.neural_network import MLPClassifier, MLPRegressor

        params.pop("random_state", None)
        if isinstance(params.get("hidden_layer_sizes"), list):
            params["hidden_layer_sizes"] = tuple(params["hidden_layer_sizes"])
        if task == "classification":
            estimator = MLPClassifier(random_state=seed, **params)
        else:
            estimator = MLPRegressor(random_state=seed, **params)
    else:
        raise AlgorithmUnavailable(f"Algorithm '{key}' is not enabled in this deployment.")

    params.pop("random_state", None)
    return estimator, _serialisable({**params, "random_state": seed})


@dataclass
class FittedModel:
    """Serializable wrapper that aligns estimator classes with market outcomes."""

    algorithm: str
    task: str
    estimator: Any
    class_count: int
    feature_names: list[str]
    hyperparameters: dict[str, Any]
    class_labels: list[int] | None = None
    scaler: Any = None

    def _prepare(self, x: np.ndarray) -> np.ndarray:
        x = np.asarray(x, dtype=float)
        if self.scaler is not None:
            return np.asarray(self.scaler.transform(x), dtype=float)
        return x

    def predict_proba(self, x: np.ndarray) -> np.ndarray:
        x = self._prepare(x)
        raw = self.estimator.predict_proba(x)
        classes = getattr(self.estimator, "classes_", None)
        if classes is None:
            classes = self.class_labels or list(range(np.asarray(raw).shape[1]))
        probabilities = np.full((len(x), self.class_count), 1e-6, dtype=float)
        for index, class_label in enumerate(np.asarray(classes)):
            target = int(class_label)
            if 0 <= target < self.class_count:
                probabilities[:, target] = np.asarray(raw)[:, index]
        totals = probabilities.sum(axis=1, keepdims=True)
        return probabilities / np.where(totals > 0, totals, 1.0)

    def predict(self, x: np.ndarray) -> np.ndarray:
        return np.asarray(self.estimator.predict(self._prepare(x)), dtype=float)

    def classes(self) -> list[int]:
        return list(range(self.class_count))


# Sequence models live in the catalog and can be explicitly selected for
# comparison/training, but stay out of automatic default sweeps on a small VPS.
SEQUENCE_ALGORITHMS = ("lstm", "gru", "transformer")


class TorchSequenceEstimator:
    """Small serialisable PyTorch sequence adapter.

    Each tabular feature vector is treated as a single timestep; the interface
    accepts ``(batch, features)`` so it can later take true rolling windows
    without changing the model registry or serving contract. Weights are
    persisted as NumPy arrays so joblib artifacts survive PyTorch version
    upgrades without relying on ``torch.load`` pickling defaults.
    """

    def __init__(
        self,
        algorithm: str,
        task: str,
        input_dim: int,
        class_count: int,
        *,
        seed: int = 42,
        hidden_size: int = 32,
        num_layers: int = 1,
        n_heads: int = 2,
        epochs: int = 25,
        batch_size: int = 32,
        learning_rate: float = 0.01,
        dropout: float = 0.0,
        weight_decay: float = 0.0001,
    ) -> None:
        self.algorithm = algorithm
        self.task = task
        self.input_dim = int(input_dim)
        self.class_count = int(class_count)
        self.seed = int(seed)
        self.hidden_size = int(hidden_size)
        self.num_layers = max(1, int(num_layers))
        self.n_heads = max(1, int(n_heads))
        self.epochs = max(1, int(epochs))
        self.batch_size = max(1, int(batch_size))
        self.learning_rate = float(learning_rate)
        self.dropout = max(0.0, float(dropout))
        self.weight_decay = max(0.0, float(weight_decay))
        self.model: Any = None
        self.classes_ = np.arange(self.class_count) if task == "classification" else None

    def _build_model(self) -> Any:
        import torch
        import torch.nn as nn

        input_dim = self.input_dim
        hidden_size = self.hidden_size
        num_layers = self.num_layers
        dropout = self.dropout
        n_heads = self.n_heads if hidden_size % max(1, self.n_heads) == 0 else 1
        class_count = self.class_count
        task = self.task
        algorithm = self.algorithm

        class SequenceNet(nn.Module):
            def __init__(self) -> None:
                super().__init__()
                self.kind = algorithm
                out_dim = class_count if task == "classification" else 1
                if algorithm in {"lstm", "gru"}:
                    recurrent_cls = nn.LSTM if algorithm == "lstm" else nn.GRU
                    self.recurrent = recurrent_cls(
                        input_size=input_dim,
                        hidden_size=hidden_size,
                        num_layers=num_layers,
                        batch_first=True,
                        dropout=dropout if num_layers > 1 else 0.0,
                    )
                    self.head = nn.Linear(hidden_size, out_dim)
                else:
                    self.projection = nn.Linear(input_dim, hidden_size)
                    layer = nn.TransformerEncoderLayer(
                        d_model=hidden_size,
                        nhead=n_heads,
                        dim_feedforward=hidden_size * 2,
                        dropout=dropout,
                        batch_first=True,
                    )
                    self.encoder = nn.TransformerEncoder(layer, num_layers=num_layers)
                    self.head = nn.Linear(hidden_size, out_dim)
                self.drop = nn.Dropout(dropout)

            def forward(self, x: Any) -> Any:
                if self.kind in {"lstm", "gru"}:
                    sequence, _ = self.recurrent(x.unsqueeze(1))
                    feature = sequence[:, -1, :]
                else:
                    projected = torch.relu(self.projection(x)).unsqueeze(1)
                    encoded = self.encoder(projected)
                    feature = encoded.mean(dim=1)
                return self.head(self.drop(feature))

        return SequenceNet()

    def fit(self, x: np.ndarray, y: np.ndarray) -> TorchSequenceEstimator:
        import torch
        import torch.nn as nn

        torch.set_num_threads(2)
        torch.manual_seed(self.seed)
        generator = torch.Generator()
        generator.manual_seed(self.seed)

        features = torch.tensor(np.asarray(x, dtype=np.float32), dtype=torch.float32)
        if self.task == "classification":
            targets = torch.tensor(np.asarray(y, dtype=np.int64), dtype=torch.long)
            criterion: Any = nn.CrossEntropyLoss()
        else:
            targets = torch.tensor(np.asarray(y, dtype=np.float32), dtype=torch.float32)
            criterion = nn.MSELoss()

        self.model = self._build_model()
        optimizer = torch.optim.Adam(
            self.model.parameters(),
            lr=self.learning_rate,
            weight_decay=self.weight_decay,
        )
        total = len(features)
        self.model.train()
        for _ in range(self.epochs):
            permutation = torch.randperm(total, generator=generator)
            for start in range(0, total, self.batch_size):
                batch = permutation[start : start + self.batch_size]
                optimizer.zero_grad()
                output = self.model(features[batch])
                if self.task == "regression":
                    output = output.reshape(-1)
                loss = criterion(output, targets[batch])
                loss.backward()
                optimizer.step()
        self.model.eval()
        return self

    def predict_proba(self, x: np.ndarray) -> np.ndarray:
        import torch

        if self.model is None:
            raise RuntimeError("Sequence model has not been fitted.")
        features = torch.tensor(np.asarray(x, dtype=np.float32), dtype=torch.float32)
        self.model.eval()
        with torch.no_grad():
            output = self.model(features)
            probabilities = torch.softmax(output, dim=1)
        return probabilities.cpu().numpy().astype(float)

    def predict(self, x: np.ndarray) -> np.ndarray:
        import torch

        if self.model is None:
            raise RuntimeError("Sequence model has not been fitted.")
        features = torch.tensor(np.asarray(x, dtype=np.float32), dtype=torch.float32)
        self.model.eval()
        with torch.no_grad():
            return self.model(features).reshape(-1).cpu().numpy().astype(float)

    def __getstate__(self) -> dict[str, Any]:
        state = self.__dict__.copy()
        model = state.pop("model", None)
        weights: dict[str, np.ndarray] | None = None
        if model is not None:
            weights = {
                name: value.detach().cpu().numpy().copy()
                for name, value in model.state_dict().items()
            }
        state["model"] = None
        return {"state": state, "weights": weights}

    def __setstate__(self, payload: dict[str, Any]) -> None:
        state = payload.get("state", {})
        self.__dict__.update(state)
        weights = payload.get("weights")
        if weights is None:
            self.model = None
            return
        import torch

        self.model = self._build_model()
        converted = {name: torch.from_numpy(np.asarray(value)) for name, value in weights.items()}
        self.model.load_state_dict(converted)
        self.model.eval()


def fit_model(
    algorithm: str,
    task: str,
    x_train: np.ndarray,
    y_train: np.ndarray,
    *,
    seed: int = 42,
    hyperparameters: dict[str, Any] | None = None,
    feature_names: list[str] | None = None,
    class_count: int = 0,
) -> FittedModel:
    key = normalize_algorithm(algorithm)
    x_train = np.asarray(x_train, dtype=float)
    if key in SEQUENCE_ALGORITHMS:
        _require_available(key)
        spec = ALGORITHMS[key]
        if task not in spec.tasks:
            raise ValueError(f"Algorithm '{key}' does not support task '{task}'.")
        params = _resolved_hyperparameters(key, hyperparameters)
        epochs = int(params.pop("epochs", 25))
        batch_size = int(params.pop("batch_size", 32))
        learning_rate = float(params.pop("learning_rate", 0.01))
        dropout = float(params.pop("dropout", 0.0))
        weight_decay = float(params.pop("weight_decay", 0.0001))
        hidden_size = int(params.pop("hidden_size", 32))
        num_layers = int(params.pop("num_layers", 1))
        n_heads = int(params.pop("n_heads", 2))
        params.pop("random_state", None)

        from sklearn.preprocessing import StandardScaler

        scaler = StandardScaler()
        scaler.fit(x_train)
        scaled = np.asarray(scaler.transform(x_train), dtype=float)
        if task == "regression":
            target = np.asarray(y_train, dtype=float)
        else:
            target = np.asarray(y_train, dtype=int)
            if len(np.unique(target)) < 2:
                raise ValueError("Training data needs at least two classes.")
        estimator = TorchSequenceEstimator(
            key,
            task,
            input_dim=int(x_train.shape[1]),
            class_count=int(class_count or (int(np.max(target)) + 1 if task == "classification" else 0)),
            seed=seed,
            hidden_size=hidden_size,
            num_layers=num_layers,
            n_heads=n_heads,
            epochs=epochs,
            batch_size=batch_size,
            learning_rate=learning_rate,
            dropout=dropout,
            weight_decay=weight_decay,
        )
        estimator.fit(scaled, target)
        used_params = _serialisable(
            {
                "hidden_size": hidden_size,
                "num_layers": num_layers,
                **({"n_heads": n_heads} if key == "transformer" else {}),
                "epochs": epochs,
                "batch_size": batch_size,
                "learning_rate": learning_rate,
                "dropout": dropout,
                "weight_decay": weight_decay,
                "random_state": seed,
            }
        )
        return FittedModel(
            algorithm=key,
            task=task,
            estimator=estimator,
            class_count=int(estimator.class_count),
            feature_names=list(feature_names or []),
            hyperparameters=used_params,
            class_labels=list(range(estimator.class_count)) if task == "classification" else None,
            scaler=scaler,
        )

    estimator, used_params = build_estimator(algorithm, task, seed=seed, hyperparameters=hyperparameters)
    scaler = None
    if ALGORITHMS[key].requires_scaling:
        from sklearn.preprocessing import StandardScaler

        scaler = StandardScaler()
        scaler.fit(x_train)
        x_train = np.asarray(scaler.transform(x_train), dtype=float)

    if task == "regression":
        y_train = np.asarray(y_train, dtype=float)
        estimator.fit(x_train, y_train)
    else:
        y_train = np.asarray(y_train, dtype=int)
        present = np.unique(y_train)
        if len(present) < 2:
            raise ValueError("Training data needs at least two classes.")
        if key == "xgboost":
            # multi:softprob needs the explicit class count when a fold or
            # small dataset does not contain every market outcome.
            try:
                estimator.set_params(num_class=int(class_count or (int(np.max(present)) + 1)))
            except (TypeError, ValueError):
                pass
        estimator.fit(x_train, y_train)

    resolved_count = class_count if class_count > 0 else (len(np.unique(y_train)) if task == "classification" else 0)
    if task == "classification":
        classes = getattr(estimator, "classes_", None)
        if classes is not None:
            resolved_count = max(resolved_count, int(np.max(classes)) + 1)

    return FittedModel(
        algorithm=key,
        task=task,
        estimator=estimator,
        class_count=resolved_count,
        feature_names=list(feature_names or []),
        hyperparameters=used_params,
        class_labels=list(range(resolved_count)) if task == "classification" else None,
        scaler=scaler,
    )
